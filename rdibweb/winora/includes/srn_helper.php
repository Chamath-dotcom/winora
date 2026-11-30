<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Generate a unique Payment Code for an enrollment (e.g., PAY-8F3A9C21)
 */
function generate_enrollment_payment_code(PDO $pdo): string
{
    while (true) {
        $code = 'PAY-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $pdo->prepare('SELECT `id` FROM `enrollments` WHERE `payment_code` = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
}

/**
 * Format sequence integer into SRN-XXX (student) or ARN-XXX (advisor)
 */
function format_srn_number(int $seq, bool $isAdvisor = false): string
{
    $prefix = $isAdvisor ? 'ARN-' : 'SRN-';
    return $prefix . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
}

/**
 * Convert all existing SRN- numbers belonging to a promoted student into ARN- numbers.
 * Updates both `users.srn` and `srn_positions` (`srn`, `left_srn`, `right_srn`).
 * Must be called inside an active DB transaction during promotion.
 */
function convert_student_srn_to_arn(PDO $pdo, int $userId): ?string
{
    // 1. Update primary SRN in `users` table (SRN-001 -> ARN-001)
    $uStmt = $pdo->prepare('SELECT `srn` FROM `users` WHERE `id` = :id FOR UPDATE');
    $uStmt->execute([':id' => $userId]);
    $currentSrn = (string)($uStmt->fetchColumn() ?? '');

    $newPrimaryArn = null;
    if ($currentSrn !== '' && str_starts_with($currentSrn, 'SRN-')) {
        $newPrimaryArn = 'ARN-' . substr($currentSrn, 4);
        $pdo->prepare('UPDATE `users` SET `srn` = :arn WHERE `id` = :id')
            ->execute([
                ':arn' => $newPrimaryArn,
                ':id'  => $userId,
            ]);
    } elseif ($currentSrn !== '' && str_starts_with($currentSrn, 'ARN-')) {
        $newPrimaryArn = $currentSrn;
    }

    // 2. Convert all positions owned by this user in `srn_positions`
    $posStmt = $pdo->prepare('SELECT * FROM `srn_positions` WHERE `user_id` = :uid FOR UPDATE');
    $posStmt->execute([':uid' => $userId]);
    $positions = $posStmt->fetchAll();

    $updPos = $pdo->prepare(
        'UPDATE `srn_positions`
         SET `srn` = :srn,
             `left_srn` = :lsrn,
             `right_srn` = :rsrn
         WHERE `id` = :pid'
    );

    foreach ($positions as $pos) {
        $pSrn = str_starts_with((string)$pos['srn'], 'SRN-')
            ? 'ARN-' . substr((string)$pos['srn'], 4)
            : (string)$pos['srn'];

        // Convert left_srn if not yet occupied by a child position
        $pLeft = (string)$pos['left_srn'];
        if ($pos['left_child_position_id'] === null && str_starts_with($pLeft, 'SRN-')) {
            $pLeft = 'ARN-' . substr($pLeft, 4);
        }

        // Convert right_srn if not yet occupied by a child position
        $pRight = (string)$pos['right_srn'];
        if ($pos['right_child_position_id'] === null && str_starts_with($pRight, 'SRN-')) {
            $pRight = 'ARN-' . substr($pRight, 4);
        }

        $updPos->execute([
            ':srn'  => $pSrn,
            ':lsrn' => $pLeft,
            ':rsrn' => $pRight,
            ':pid'  => (int)$pos['id'],
        ]);
    }

    return $newPrimaryArn;
}

/**
 * Find the first open Left or Right leg under a given root position using Breadth-First Search (BFS).
 */
function find_open_binary_slot(PDO $pdo, int $rootPositionId): ?array
{
    $queue = [$rootPositionId];
    $visited = [];

    while (!empty($queue)) {
        $currId = array_shift($queue);
        if (isset($visited[$currId])) {
            continue;
        }
        $visited[$currId] = true;

        $stmt = $pdo->prepare('SELECT * FROM `srn_positions` WHERE `id` = :id FOR UPDATE');
        $stmt->execute([':id' => $currId]);
        $pos = $stmt->fetch();

        if (!$pos) {
            continue;
        }

        if ($pos['left_child_position_id'] === null) {
            return [
                'parent_position' => $pos,
                'leg'             => 'left',
                'reserved_srn'    => (string)$pos['left_srn'],
            ];
        }

        if ($pos['right_child_position_id'] === null) {
            return [
                'parent_position' => $pos,
                'leg'             => 'right',
                'reserved_srn'    => (string)$pos['right_srn'],
            ];
        }

        $queue[] = (int)$pos['left_child_position_id'];
        $queue[] = (int)$pos['right_child_position_id'];
    }

    return null;
}

/**
 * Allocate an SRN / ARN Position for a Main Course enrollment.
 * Must be called inside an active DB transaction.
 */
function assign_student_srn_position(PDO $pdo, int $studentId, int $enrollmentId, int $sponsorId): array
{
    // 1. Return existing position if already assigned
    $existingStmt = $pdo->prepare('SELECT * FROM `srn_positions` WHERE `enrollment_id` = :eid LIMIT 1');
    $existingStmt->execute([':eid' => $enrollmentId]);
    $existing = $existingStmt->fetch();

    if ($existing) {
        return $existing;
    }

    // Check whether this user is already an Advisor (is_advisor = 1)
    $uRoleStmt = $pdo->prepare('SELECT `is_advisor` FROM `users` WHERE `id` = :uid LIMIT 1');
    $uRoleStmt->execute([':uid' => $studentId]);
    $isAdvisor = ((int)$uRoleStmt->fetchColumn()) === 1;

    // 2. Find highest sequence number across both SRN- and ARN- numbers
    $maxSeqStmt = $pdo->query(
        "SELECT COALESCE(MAX(GREATEST(
            CAST(SUBSTRING(`srn`, 5) AS UNSIGNED),
            CAST(SUBSTRING(`left_srn`, 5) AS UNSIGNED),
            CAST(SUBSTRING(`right_srn`, 5) AS UNSIGNED)
        )), 0)
        FROM `srn_positions`
        FOR UPDATE"
    );
    $highestSeq = (int)$maxSeqStmt->fetchColumn();

    // 3. Check existing positions owned by this user
    $userPosStmt = $pdo->prepare(
        'SELECT * FROM `srn_positions` WHERE `user_id` = :uid ORDER BY `position_no` ASC FOR UPDATE'
    );
    $userPosStmt->execute([':uid' => $studentId]);
    $userPositions = $userPosStmt->fetchAll();
    $positionNo = count($userPositions) + 1;

    $parentPositionId = null;
    $leg              = null;
    $assignedSrn      = null;

    if ($positionNo >= 2 && !empty($userPositions)) {
        // 2nd or 3rd Main Course: place under this user's own 1st Position
        $firstPos = $userPositions[0];
        $slot = find_open_binary_slot($pdo, (int)$firstPos['id']);
        if ($slot !== null) {
            $parentPositionId = (int)$slot['parent_position']['id'];
            $leg              = $slot['leg'];
            // Preserve numeric sequence from reserved slot, apply SRN- or ARN- based on user's current status
            $slotSeq     = (int)substr($slot['reserved_srn'], 4);
            $assignedSrn = format_srn_number($slotSeq, $isAdvisor);
        }
    } elseif ($sponsorId > 0) {
        // 1st Main Course: place under Sponsor's open Left/Right leg
        $spPosStmt = $pdo->prepare(
            'SELECT * FROM `srn_positions` WHERE `user_id` = :sid ORDER BY `position_no` ASC LIMIT 1 FOR UPDATE'
        );
        $spPosStmt->execute([':sid' => $sponsorId]);
        $sponsorFirstPos = $spPosStmt->fetch();

        if ($sponsorFirstPos) {
            $slot = find_open_binary_slot($pdo, (int)$sponsorFirstPos['id']);
            if ($slot !== null) {
                $parentPositionId = (int)$slot['parent_position']['id'];
                $leg              = $slot['leg'];
                $slotSeq          = (int)substr($slot['reserved_srn'], 4);
                $assignedSrn      = format_srn_number($slotSeq, $isAdvisor);
            }
        }
    }

    if ($assignedSrn === null) {
        $highestSeq++;
        $assignedSrn = format_srn_number($highestSeq, $isAdvisor);
    }

    // Reserve next 2 consecutive numbers as Left Leg & Right Leg
    $leftSrn  = format_srn_number(++$highestSeq, $isAdvisor);
    $rightSrn = format_srn_number(++$highestSeq, $isAdvisor);

    $ins = $pdo->prepare(
        'INSERT INTO `srn_positions` (
            `user_id`, `enrollment_id`, `position_no`, `srn`, `left_srn`, `right_srn`,
            `parent_position_id`, `leg`, `created_at`
         ) VALUES (
            :uid, :eid, :pno, :srn, :lsrn, :rsrn,
            :pid, :leg, NOW()
         )'
    );
    $ins->execute([
        ':uid'  => $studentId,
        ':eid'  => $enrollmentId,
        ':pno'  => $positionNo,
        ':srn'  => $assignedSrn,
        ':lsrn' => $leftSrn,
        ':rsrn' => $rightSrn,
        ':pid'  => $parentPositionId,
        ':leg'  => $leg,
    ]);

    $newPosId = (int)$pdo->lastInsertId();

    if ($parentPositionId !== null && $leg !== null) {
        $col = $leg === 'left' ? '`left_child_position_id`' : '`right_child_position_id`';
        $pdo->prepare("UPDATE `srn_positions` SET {$col} = :cid WHERE `id` = :pid")
            ->execute([
                ':cid' => $newPosId,
                ':pid' => $parentPositionId,
            ]);
    }

    if ($positionNo === 1) {
        $pdo->prepare('UPDATE `users` SET `srn` = :srn WHERE `id` = :uid AND `srn` IS NULL')
            ->execute([
                ':srn' => $assignedSrn,
                ':uid' => $studentId,
            ]);
    }

    return [
        'id'                 => $newPosId,
        'user_id'            => $studentId,
        'enrollment_id'      => $enrollmentId,
        'position_no'        => $positionNo,
        'srn'                => $assignedSrn,
        'left_srn'           => $leftSrn,
        'right_srn'          => $rightSrn,
        'parent_position_id' => $parentPositionId,
        'leg'                => $leg,
    ];
}