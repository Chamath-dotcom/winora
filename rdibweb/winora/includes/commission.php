<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/srn_helper.php';

/**
 * Approve a submitted payment inside a single ACID transaction with row-level locking.
 * - Direct Commission (5,000 LKR): credited to registering advisor on first approved payment (all courses)
 * - Main Courses: creates Binary SRN Position (Main SRN + Left SRN + Right SRN) and awards
 *   Upline Pair Commission (2,500 LKR) when an ancestor position's Left & Right legs are both paid.
 */
function approve_payment(int $paymentId, int $adminId): array
{
    $pdo = db();

    try {
        $pdo->beginTransaction();

        // 1. Lock payment row
        $payStmt = $pdo->prepare('SELECT * FROM `payments` WHERE `id` = :pid FOR UPDATE');
        $payStmt->execute([':pid' => $paymentId]);
        $payment = $payStmt->fetch();

        if (!$payment) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment record not found.'];
        }

        if ($payment['status'] !== 'submitted') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment has already been processed (status: ' . $payment['status'] . ').'];
        }

        $enrollmentId = (int)$payment['enrollment_id'];

        // Lock enrollment row with FOR UPDATE
        $enrStmt = $pdo->prepare(
            'SELECT e.*,
                    s.`full_name` AS student_name, s.`email` AS student_email, s.`srn` AS existing_srn,
                    a.`id` AS advisor_id, a.`full_name` AS advisor_name, a.`email` AS advisor_email,
                    a.`is_advisor` AS advisor_is_active,
                    c.`title` AS course_title, c.`course_type` AS course_type
             FROM `enrollments` e
             INNER JOIN `users` s ON s.`id` = e.`student_id`
             INNER JOIN `users` a ON a.`id` = e.`registered_by`
             INNER JOIN `courses` c ON c.`id` = e.`course_id`
             WHERE e.`id` = :eid
             FOR UPDATE'
        );
        $enrStmt->execute([':eid' => $enrollmentId]);
        $enrollment = $enrStmt->fetch();

        if (!$enrollment) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Associated enrollment record not found.'];
        }

        $prevApprovedStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `payments` WHERE `enrollment_id` = :eid AND `status` = 'approved' AND `id` != :pid"
        );
        $prevApprovedStmt->execute([
            ':eid' => $enrollmentId,
            ':pid' => $paymentId,
        ]);
        $isFirstApprovedPayment = ((int)$prevApprovedStmt->fetchColumn()) === 0;

        // Step 1: Mark payment approved
        $updPay = $pdo->prepare(
            "UPDATE `payments`
             SET `status` = 'approved',
                 `reviewed_by` = :admin_id,
                 `reviewed_at` = NOW()
             WHERE `id` = :pid AND `status` = 'submitted'"
        );
        $updPay->execute([
            ':admin_id' => $adminId,
            ':pid'      => $paymentId,
        ]);

        if ($updPay->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Concurrent approval detected; payment was already processed.'];
        }

        $paymentAmount = round((float)$payment['amount'], 2);
        $oldPaidAmount = round((float)$enrollment['paid_amount'], 2);
        $totalFee      = round((float)$enrollment['total_fee'], 2);
        $newPaidAmount = round($oldPaidAmount + $paymentAmount, 2);
        $isFullyPaid   = ($newPaidAmount + 0.009 >= $totalFee);
        $newStatus     = $isFullyPaid ? 'paid' : 'partially_paid';
        $courseType    = (string)($enrollment['course_type'] ?? 'main');
        $regAdvisorId  = (int)$enrollment['registered_by'];

        $directCommissionAmt = round((float)(get_setting('direct_commission', 5000) ?? 5000), 2);
        $uplineCommissionAmt = round((float)(get_setting('upline_commission', 2500) ?? 2500), 2);

        $commIns = $pdo->prepare(
            "INSERT IGNORE INTO `commissions` (
                `beneficiary_id`, `enrollment_id`, `payment_id`, `type`, `level`, `amount`, `status`, `created_at`
             ) VALUES (
                :beneficiary_id, :enrollment_id, :payment_id, :type, :level, :amount, 'earned', NOW()
             )"
        );

        // Assign Binary SRN Position for Main Courses
        $studentSrn   = (string)($enrollment['existing_srn'] ?? '');
        $reservedInfo = '';
        $positionRow  = null;

        if ($courseType === 'main') {
            $positionRow  = assign_student_srn_position($pdo, (int)$enrollment['student_id'], $enrollmentId, $regAdvisorId);
            $studentSrn   = (string)$positionRow['srn'];
            $reservedInfo = " (Left: {$positionRow['left_srn']} | Right: {$positionRow['right_srn']})";
        }

        // Step 2: Direct Commission (credited to registering advisor on first approved payment)
        if ($isFirstApprovedPayment) {
            $updEnrFirst = $pdo->prepare(
                'UPDATE `enrollments`
                 SET `paid_amount` = :paid_amount,
                     `status` = :status,
                     `first_paid_at` = COALESCE(`first_paid_at`, NOW()),
                     `fully_paid_at` = :fully_paid_at
                 WHERE `id` = :eid'
            );
            $updEnrFirst->execute([
                ':paid_amount'   => number_format($newPaidAmount, 2, '.', ''),
                ':status'        => $newStatus,
                ':fully_paid_at' => $isFullyPaid ? date('Y-m-d H:i:s') : null,
                ':eid'           => $enrollmentId,
            ]);

            if ($directCommissionAmt > 0 && (int)$enrollment['advisor_is_active'] === 1) {
                $commIns->execute([
                    ':beneficiary_id' => $regAdvisorId,
                    ':enrollment_id'  => $enrollmentId,
                    ':payment_id'     => $paymentId,
                    ':type'           => 'direct',
                    ':level'          => 0,
                    ':amount'         => number_format($directCommissionAmt, 2, '.', ''),
                ]);

                if ($commIns->rowCount() > 0) {
                    $srnLabel = $studentSrn !== '' ? " ({$studentSrn})" : '';
                    queue_email(
                        $enrollment['advisor_email'],
                        $regAdvisorId,
                        'commission_earned',
                        APP_NAME . ' - Direct Commission Earned (' . format_lkr($directCommissionAmt) . ')',
                        [
                            'name'         => $enrollment['advisor_name'],
                            'amount'       => $directCommissionAmt,
                            'type'         => 'direct',
                            'level'        => 0,
                            'student_name' => $enrollment['student_name'] . $srnLabel,
                            'course_title' => $enrollment['course_title'],
                        ]
                    );
                }
            }
        } else {
            $updEnrNext = $pdo->prepare(
                'UPDATE `enrollments`
                 SET `paid_amount` = :paid_amount,
                     `status` = :status,
                     `fully_paid_at` = CASE WHEN :is_full = 1 THEN COALESCE(`fully_paid_at`, NOW()) ELSE `fully_paid_at` END
                 WHERE `id` = :eid'
            );
            $updEnrNext->execute([
                ':paid_amount' => number_format($newPaidAmount, 2, '.', ''),
                ':status'      => $newStatus,
                ':is_full'     => $isFullyPaid ? 1 : 0,
                ':eid'         => $enrollmentId,
            ]);
        }

        // Step 3: Binary Pair Upline Commission (2,500 LKR)
        $uplineCreditedCount = 0;
        if ($isFullyPaid && $uplineCommissionAmt > 0 && $courseType === 'main' && $positionRow !== null) {
            $currParentPosId = $positionRow['parent_position_id'] !== null ? (int)$positionRow['parent_position_id'] : 0;
            $uplineLevel     = 1;
            $visitedPos      = [];

            while ($currParentPosId > 0 && !isset($visitedPos[$currParentPosId])) {
                $visitedPos[$currParentPosId] = true;

                $pStmt = $pdo->prepare(
                    'SELECT p.*, u.`full_name`, u.`email`, u.`role`, u.`is_advisor`, u.`status`
                     FROM `srn_positions` p
                     INNER JOIN `users` u ON u.`id` = p.`user_id`
                     WHERE p.`id` = :pid
                     FOR UPDATE'
                );
                $pStmt->execute([':pid' => $currParentPosId]);
                $parentPos = $pStmt->fetch();

                if (!$parentPos) {
                    break;
                }

                if (
                    (int)$parentPos['pair_paid'] === 0 &&
                    $parentPos['left_child_position_id'] !== null &&
                    $parentPos['right_child_position_id'] !== null
                ) {
                    $legCheck = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM `srn_positions` cp
                         INNER JOIN `enrollments` ce ON ce.`id` = cp.`enrollment_id`
                         WHERE cp.`id` IN (:lid, :rid)
                           AND ce.`status` = 'paid'"
                    );
                    $legCheck->execute([
                        ':lid' => (int)$parentPos['left_child_position_id'],
                        ':rid' => (int)$parentPos['right_child_position_id'],
                    ]);

                    if ((int)$legCheck->fetchColumn() === 2) {
                        $beneficiaryId = (int)$parentPos['user_id'];

                        $pdo->prepare('UPDATE `srn_positions` SET `pair_paid` = 1 WHERE `id` = :pid')
                            ->execute([':pid' => $currParentPosId]);

                        if ($parentPos['role'] !== 'super_admin' && (int)$parentPos['is_advisor'] === 1 && $parentPos['status'] === 'active') {
                            $commIns->execute([
                                ':beneficiary_id' => $beneficiaryId,
                                ':enrollment_id'  => $enrollmentId,
                                ':payment_id'     => $paymentId,
                                ':type'           => 'upline',
                                ':level'          => $uplineLevel,
                                ':amount'         => number_format($uplineCommissionAmt, 2, '.', ''),
                            ]);

                            if ($commIns->rowCount() > 0) {
                                $uplineCreditedCount++;
                                queue_email(
                                    (string)$parentPos['email'],
                                    $beneficiaryId,
                                    'commission_earned',
                                    APP_NAME . ' - Upline Pair Commission Earned (' . format_lkr($uplineCommissionAmt) . ')',
                                    [
                                        'name'         => $parentPos['full_name'],
                                        'amount'       => $uplineCommissionAmt,
                                        'type'         => 'upline',
                                        'level'        => $uplineLevel,
                                        'student_name' => "Pair Completed on {$parentPos['srn']} ({$parentPos['left_srn']} & {$parentPos['right_srn']})",
                                        'course_title' => $enrollment['course_title'],
                                    ]
                                );
                            }
                        }
                    }
                }

                $currParentPosId = $parentPos['parent_position_id'] !== null ? (int)$parentPos['parent_position_id'] : 0;
                $uplineLevel++;
            }
        }

        // Step 4: Queue emails to Student and Advisor
        $balanceRemaining = max(0.0, round($totalFee - $newPaidAmount, 2));

        if ($isFullyPaid) {
            queue_email(
                $enrollment['student_email'],
                (int)$enrollment['student_id'],
                'fully_paid',
                APP_NAME . ' - Officially Enrolled!' . ($studentSrn !== '' ? ' SRN: ' . $studentSrn : '') . ' (' . $enrollment['course_title'] . ')',
                [
                    'name'           => $enrollment['student_name'],
                    'srn'            => $studentSrn,
                    'course_title'   => $enrollment['course_title'],
                    'amount'         => $paymentAmount,
                    'bank_reference' => $payment['bank_reference'],
                    'total_fee'      => $totalFee,
                ]
            );
        } else {
            queue_email(
                $enrollment['student_email'],
                (int)$enrollment['student_id'],
                'payment_received',
                APP_NAME . ' - Payment Received' . ($studentSrn !== '' ? ' & SRN Issued: ' . $studentSrn : ''),
                [
                    'name'           => $enrollment['student_name'],
                    'srn'            => $studentSrn,
                    'course_title'   => $enrollment['course_title'],
                    'amount'         => $paymentAmount,
                    'bank_reference' => $payment['bank_reference'],
                    'total_fee'      => $totalFee,
                    'paid_amount'    => $newPaidAmount,
                    'balance'        => $balanceRemaining,
                ]
            );
        }

        $srnMsgPart = $studentSrn !== '' ? "Assigned SRN: {$studentSrn}{$reservedInfo} | " : '';
        queue_email(
            $enrollment['advisor_email'],
            $regAdvisorId,
            'generic',
            APP_NAME . ' - Payment Approved (#' . $paymentId . ' - ' . $enrollment['student_name'] . ')',
            [
                'name'    => $enrollment['advisor_name'],
                'message' => "The payment of " . format_lkr($paymentAmount)
                           . " (Ref: {$payment['bank_reference']}) for {$enrollment['student_name']} ({$enrollment['course_title']}) has been approved. "
                           . $srnMsgPart . "Enrollment status: " . strtoupper($newStatus) . ".",
            ]
        );

        // Step 5: Audit log
        audit_log('payment_approved', 'payments', $paymentId, [
            'enrollment_id'         => $enrollmentId,
            'course_type'           => $courseType,
            'student_srn'           => $studentSrn,
            'reviewed_by'           => $adminId,
            'amount'                => $paymentAmount,
            'new_paid_amount'       => $newPaidAmount,
            'new_enrollment_status' => $newStatus,
            'is_first_payment'      => $isFirstApprovedPayment,
            'is_fully_paid'         => $isFullyPaid,
            'upline_commissions'    => $uplineCreditedCount,
        ]);

        $pdo->commit();

        $flashSrn = $studentSrn !== '' ? " | SRN: {$studentSrn}{$reservedInfo}" : '';
        return [
            'ok'      => true,
            'message' => 'Payment #' . $paymentId . ' approved (' . format_lkr($paymentAmount) . ')' . $flashSrn . ' | Status: ' . strtoupper($newStatus) . '.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('approve_payment error for payment #' . $paymentId . ': ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Error approving payment: ' . $e->getMessage()];
    }
}

/**
 * Reject a submitted payment with a mandatory reason and notify the advisor.
 */
function reject_payment(int $paymentId, int $adminId, string $reason): array
{
    $reason = trim($reason);
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Rejection reason is required.'];
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT p.*,
                    e.`id` AS enrollment_id,
                    s.`full_name` AS student_name,
                    a.`id` AS advisor_id, a.`full_name` AS advisor_name, a.`email` AS advisor_email,
                    c.`title` AS course_title
             FROM `payments` p
             INNER JOIN `enrollments` e ON e.`id` = p.`enrollment_id`
             INNER JOIN `users` s ON s.`id` = e.`student_id`
             INNER JOIN `users` a ON a.`id` = p.`submitted_by`
             INNER JOIN `courses` c ON c.`id` = e.`course_id`
             WHERE p.`id` = :pid
             FOR UPDATE"
        );
        $stmt->execute([':pid' => $paymentId]);
        $payment = $stmt->fetch();

        if (!$payment) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment record not found.'];
        }

        if ($payment['status'] !== 'submitted') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Payment has already been processed (status: ' . $payment['status'] . ').'];
        }

        $upd = $pdo->prepare(
            "UPDATE `payments`
             SET `status` = 'rejected',
                 `reject_reason` = :reason,
                 `reviewed_by` = :admin_id,
                 `reviewed_at` = NOW()
             WHERE `id` = :pid AND `status` = 'submitted'"
        );
        $upd->execute([
            ':reason'   => $reason,
            ':admin_id' => $adminId,
            ':pid'      => $paymentId,
        ]);

        queue_email(
            $payment['advisor_email'],
            (int)$payment['advisor_id'],
            'payment_rejected',
            APP_NAME . ' - Payment Receipt Rejected (#' . $paymentId . ')',
            [
                'name'           => $payment['advisor_name'],
                'payment_id'     => $paymentId,
                'student_name'   => $payment['student_name'],
                'course_title'   => $payment['course_title'],
                'amount'         => $payment['amount'],
                'bank_reference' => $payment['bank_reference'],
                'reject_reason'  => $reason,
                'resubmit_url'   => BASE_URL . '/advisor/submit_payment.php?enrollment_id=' . (int)$payment['enrollment_id'],
            ]
        );

        audit_log('payment_rejected', 'payments', $paymentId, [
            'enrollment_id'  => (int)$payment['enrollment_id'],
            'reviewed_by'    => $adminId,
            'amount'         => $payment['amount'],
            'bank_reference' => $payment['bank_reference'],
            'reject_reason'  => $reason,
        ]);

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => 'Payment #' . $paymentId . ' has been rejected and the advisor has been notified.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('reject_payment error for payment #' . $paymentId . ': ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Error rejecting payment: ' . $e->getMessage()];
    }
}