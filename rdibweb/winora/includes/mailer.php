<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

/**
 * Render a clean, responsive Winora-branded HTML email template.
 */
function render_email_template(string $template, array $data = []): string
{
    $appName    = e_(APP_NAME);
    $baseUrl    = e_(BASE_URL);
    $loginUrl   = e_($data['login_url'] ?? (BASE_URL . '/auth/login.php'));
    $recipient  = e_($data['name'] ?? ($data['student_name'] ?? ($data['advisor_name'] ?? 'Member')));
    $year       = date('Y');

    $bodySection = '';

    switch ($template) {
        case 'welcome':
            $email       = e_($data['email'] ?? '');
            $tempPw      = e_($data['temp_password'] ?? '');
            $course      = e_($data['course_title'] ?? '');
            $advisor     = e_($data['advisor_name'] ?? '');
            $mode        = e_(ucfirst((string)($data['delivery_mode'] ?? '')));
            $plan        = e_(ucfirst((string)($data['payment_plan'] ?? '')));
            $fee         = e_(isset($data['total_fee']) ? format_lkr($data['total_fee']) : '');
            $payableNow  = e_(isset($data['payable_now']) ? format_lkr($data['payable_now']) : $fee);
            $paymentCode = e_($data['payment_code'] ?? '');
            $payUrl      = e_($data['pay_url'] ?? (BASE_URL . '/pay.php?code=' . urlencode((string)($data['payment_code'] ?? ''))));

            $paymentGatewayBlock = '';
            if ($paymentCode !== '') {
                $paymentGatewayBlock = <<<HTML
                <table role="presentation" width="100%" cellpadding="14" cellspacing="0" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;margin-bottom:18px;">
                    <tr>
                        <td style="font-size:14px;color:#1e3a8a;line-height:1.6;">
                            <div style="font-weight:700;font-size:15px;margin-bottom:6px;">Option 1: Instant Online Payment (Gateway)</div>
                            <div><strong>Payment Code:</strong> <code style="background:#ffffff;color:#1d4ed8;padding:3px 8px;border-radius:4px;font-weight:700;font-size:15px;border:1px solid #93c5fd;">{$paymentCode}</code></div>
                            <div style="margin-top:4px;"><strong>Amount Due Now ({$plan} Plan):</strong> <strong>{$payableNow}</strong></div>
                            <div style="margin-top:12px;">
                                <a href="{$payUrl}" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:700;padding:11px 22px;border-radius:6px;font-size:14px;">Pay Online Now &amp; Get SRN Instantly</a>
                            </div>
                        </td>
                    </tr>
                </table>
                <table role="presentation" width="100%" cellpadding="12" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:18px;">
                    <tr>
                        <td style="font-size:14px;color:#334155;line-height:1.6;">
                            <div style="font-weight:700;color:#0f172a;margin-bottom:4px;">Option 2: Bank Deposit via Advisor</div>
                            <div>If you prefer paying via bank deposit, send your deposit slip to your advisor <strong>{$advisor}</strong> for admin verification. Your official <strong>SRN (Student Registration Number)</strong> will be issued once your payment is approved.</div>
                        </td>
                    </tr>
                </table>
HTML;
            }

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Registration Confirmed - Welcome to {$appName}!</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    Your preliminary registration for <strong>{$course}</strong> has been created by your advisor <strong>{$advisor}</strong>.
                </p>
                {$paymentGatewayBlock}
                <table role="presentation" width="100%" cellpadding="12" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:18px;">
                    <tr>
                        <td style="font-size:14px;color:#334155;line-height:1.6;">
                            <div style="font-weight:700;color:#0f172a;margin-bottom:6px;">Your Portal Login Credentials</div>
                            <div><strong>Login URL:</strong> <a href="{$loginUrl}" style="color:#2563eb;">{$loginUrl}</a></div>
                            <div><strong>Email:</strong> {$email}</div>
                            <div><strong>Temporary Password:</strong> <code style="background:#fee2e2;color:#b91c1c;padding:2px 6px;border-radius:4px;font-weight:700;">{$tempPw}</code></div>
                        </td>
                    </tr>
                </table>
                <p style="margin:0 0 16px;font-size:13px;color:#64748b;line-height:1.5;">
                    For security, you will be prompted to set a new password upon your first sign-in.
                </p>
                <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="border-top:1px solid #e2e8f0;font-size:14px;color:#334155;margin-bottom:20px;">
                    <tr><td width="40%" style="color:#64748b;">Course:</td><td><strong>{$course}</strong></td></tr>
                    <tr><td style="color:#64748b;">Delivery &amp; Plan:</td><td>{$mode} / {$plan} Payment</td></tr>
                    <tr><td style="color:#64748b;">Total Course Fee:</td><td><strong>{$fee}</strong></td></tr>
                </table>
                <div style="text-align:center;margin:22px 0 8px;">
                    <a href="{$loginUrl}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 26px;border-radius:6px;font-size:14px;">Sign In to Student Portal</a>
                </div>
HTML;
            break;

        case 'advisor_registration_confirmation':
            $studentName = e_($data['student_name'] ?? '');
            $studentMail = e_($data['student_email'] ?? '');
            $phone       = e_($data['student_phone'] ?? '');
            $course      = e_($data['course_title'] ?? '');
            $mode        = e_(ucfirst((string)($data['delivery_mode'] ?? '')));
            $plan        = e_(ucfirst((string)($data['payment_plan'] ?? '')));
            $fee         = e_(isset($data['total_fee']) ? format_lkr($data['total_fee']) : '');
            $paymentCode = e_($data['payment_code'] ?? '');
            $pendingUrl  = e_($data['pending_url'] ?? (BASE_URL . '/advisor/pending.php'));

            $codeRow = $paymentCode !== ''
                ? '<tr><td style="color:#64748b;">Gateway Payment Code:</td><td><code>' . $paymentCode . '</code></td></tr>'
                : '';

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Student Registration Confirmed</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Hello <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    You have successfully registered a new student under your advisor network. Below are the enrollment details:
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:18px;">
                    <tr><td width="38%" style="color:#64748b;">Student Name:</td><td><strong>{$studentName}</strong></td></tr>
                    <tr><td style="color:#64748b;">Email / Phone:</td><td>{$studentMail} / {$phone}</td></tr>
                    <tr><td style="color:#64748b;">Course:</td><td><strong>{$course}</strong></td></tr>
                    <tr><td style="color:#64748b;">Mode &amp; Plan:</td><td>{$mode} / {$plan}</td></tr>
                    <tr><td style="color:#64748b;">Total Fee:</td><td><strong>{$fee}</strong></td></tr>
                    {$codeRow}
                </table>
                <div style="text-align:center;">
                    <a href="{$pendingUrl}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">Submit Payment Receipt</a>
                </div>
HTML;
            break;

        case 'payment_submitted_to_staff':
            $paymentId   = e_((string)($data['payment_id'] ?? ''));
            $enrId       = e_((string)($data['enrollment_id'] ?? ''));
            $advisorName = e_($data['advisor_name'] ?? '');
            $studentName = e_($data['student_name'] ?? '');
            $course      = e_($data['course_title'] ?? '');
            $amount      = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $paidDate    = e_($data['paid_date'] ?? '');
            $bankRef     = e_($data['bank_reference'] ?? '');
            $queueUrl    = e_($data['queue_url'] ?? (BASE_URL . '/admin/approval_queue.php'));

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">New Payment Receipt Submitted (#{$paymentId})</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Hello <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    Advisor <strong>{$advisorName}</strong> has uploaded a bank deposit slip requiring verification:
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:20px;">
                    <tr><td width="38%" style="color:#64748b;">Payment / Enr ID:</td><td>#{$paymentId} / Enrollment #{$enrId}</td></tr>
                    <tr><td style="color:#64748b;">Student:</td><td><strong>{$studentName}</strong></td></tr>
                    <tr><td style="color:#64748b;">Course:</td><td>{$course}</td></tr>
                    <tr><td style="color:#64748b;">Amount Paid:</td><td><strong style="color:#16a34a;">{$amount}</strong></td></tr>
                    <tr><td style="color:#64748b;">Paid Date:</td><td>{$paidDate}</td></tr>
                    <tr><td style="color:#64748b;">Bank Reference:</td><td><code>{$bankRef}</code></td></tr>
                </table>
                <div style="text-align:center;">
                    <a href="{$queueUrl}" style="display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">Review in Approval Queue</a>
                </div>
HTML;
            break;

        case 'payment_received':
            $course   = e_($data['course_title'] ?? '');
            $amount   = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $bankRef  = e_($data['bank_reference'] ?? '');
            $totalFee = e_(isset($data['total_fee']) ? format_lkr($data['total_fee']) : '');
            $paidSum  = e_(isset($data['paid_amount']) ? format_lkr($data['paid_amount']) : '');
            $balance  = e_(isset($data['balance']) ? format_lkr($data['balance']) : '');
            $srn      = e_($data['srn'] ?? '');
            $dashUrl  = e_($data['dashboard_url'] ?? (BASE_URL . '/student/dashboard.php'));

            $srnBanner = $srn !== ''
                ? '<div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:10px 14px;border-radius:6px;font-size:14px;margin-bottom:16px;"><strong>Student Registration Number (SRN):</strong> <code style="font-size:15px;font-weight:700;">' . $srn . '</code></div>'
                : '';

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Payment Received &amp; Verified</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                {$srnBanner}
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    Thank you! We have verified your payment of <strong style="color:#16a34a;">{$amount}</strong> (Ref: <code>{$bankRef}</code>) for <strong>{$course}</strong>.
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:18px;">
                    <tr><td width="42%" style="color:#64748b;">Total Course Fee:</td><td>{$totalFee}</td></tr>
                    <tr><td style="color:#64748b;">Total Paid to Date:</td><td><strong style="color:#16a34a;">{$paidSum}</strong></td></tr>
                    <tr><td style="color:#64748b;">Remaining Balance:</td><td><strong style="color:#dc2626;">{$balance}</strong></td></tr>
                </table>
                <div style="text-align:center;">
                    <a href="{$dashUrl}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">Access Course Materials</a>
                </div>
HTML;
            break;

        case 'fully_paid':
            $course   = e_($data['course_title'] ?? '');
            $amount   = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $bankRef  = e_($data['bank_reference'] ?? '');
            $totalFee = e_(isset($data['total_fee']) ? format_lkr($data['total_fee']) : '');
            $srn      = e_($data['srn'] ?? '');
            $dashUrl  = e_($data['dashboard_url'] ?? (BASE_URL . '/student/dashboard.php'));

            $srnBlock = $srn !== ''
                ? '<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:10px 14px;border-radius:6px;font-size:14px;color:#0f172a;margin-bottom:16px;text-align:center;">Official Student Registration Number (SRN): <strong style="font-size:16px;color:#1d4ed8;">' . $srn . '</strong></div>'
                : '';

            $bodySection = <<<HTML
                <div style="background:#dcfce7;border:1px solid #86efac;color:#166534;padding:12px 16px;border-radius:6px;font-weight:700;font-size:15px;margin-bottom:16px;text-align:center;">
                    Congratulations! You are now officially enrolled in {$course}
                </div>
                {$srnBlock}
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    We have verified your payment of <strong>{$amount}</strong> (Ref: <code>{$bankRef}</code>). Your total course fee of <strong>{$totalFee}</strong> is now settled in full, and <strong>you are now officially enrolled</strong>!
                </p>
                <div style="text-align:center;">
                    <a href="{$dashUrl}" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 26px;border-radius:6px;font-size:14px;">Go to My Course Dashboard</a>
                </div>
HTML;
            break;

        case 'payment_rejected':
            $paymentId   = e_((string)($data['payment_id'] ?? ''));
            $studentName = e_($data['student_name'] ?? '');
            $course      = e_($data['course_title'] ?? '');
            $amount      = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $bankRef     = e_($data['bank_reference'] ?? '');
            $reason      = nl2br(e_($data['reject_reason'] ?? 'No specific reason provided.'));
            $resubmitUrl = e_($data['resubmit_url'] ?? (BASE_URL . '/advisor/pending.php'));

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#b91c1c;font-size:20px;">Payment Receipt Rejected (#{$paymentId})</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Hello <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    The payment receipt submitted for student <strong>{$studentName}</strong> ({$course}) could not be approved.
                </p>
                <div style="background:#fef2f2;border-left:4px solid #dc2626;padding:12px 16px;margin-bottom:18px;border-radius:4px;">
                    <div style="font-size:12px;text-transform:uppercase;font-weight:700;color:#991b1b;margin-bottom:4px;">Rejection Reason</div>
                    <div style="font-size:14px;color:#7f1d1d;">{$reason}</div>
                </div>
                <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:20px;">
                    <tr><td width="38%" style="color:#64748b;">Amount Submitted:</td><td>{$amount}</td></tr>
                    <tr><td style="color:#64748b;">Bank Reference:</td><td><code>{$bankRef}</code></td></tr>
                </table>
                <div style="text-align:center;">
                    <a href="{$resubmitUrl}" style="display:inline-block;background:#dc2626;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">Resubmit Valid Receipt</a>
                </div>
HTML;
            break;

        case 'balance_reminder':
            $course      = e_($data['course_title'] ?? '');
            $totalFee    = e_(isset($data['total_fee']) ? format_lkr($data['total_fee']) : '');
            $paidAmt     = e_(isset($data['paid_amount']) ? format_lkr($data['paid_amount']) : '');
            $balance     = e_(isset($data['balance']) ? format_lkr($data['balance']) : '');
            $advisorName = e_($data['advisor_name'] ?? 'your Advisor');
            $advisorTel  = e_($data['advisor_phone'] ?? '');

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Course Fee Balance Reminder</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    This is a friendly reminder regarding the remaining installment balance for your enrollment in <strong>{$course}</strong>.
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;font-size:14px;color:#334155;margin-bottom:18px;">
                    <tr><td width="42%" style="color:#78350f;">Total Course Fee:</td><td>{$totalFee}</td></tr>
                    <tr><td style="color:#78350f;">Amount Paid:</td><td>{$paidAmt}</td></tr>
                    <tr><td style="color:#78350f;">Remaining Balance Due:</td><td><strong style="color:#b45309;font-size:16px;">{$balance}</strong></td></tr>
                </table>
                <p style="margin:0 0 12px;font-size:14px;color:#334155;line-height:1.6;">
                    Please coordinate with <strong>{$advisorName}</strong> {$advisorTel} to complete your balance payment.
                </p>
HTML;
            break;

        case 'promoted_to_advisor':
            $advisorUrl = e_($data['advisor_url'] ?? (BASE_URL . '/advisor/dashboard.php'));

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Congratulations! You Are Now a {$appName} Advisor</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    We are excited to inform you that your account has been officially promoted to <strong>{$appName} Advisor</strong> status!
                </p>
                <div style="text-align:center;">
                    <a href="{$advisorUrl}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 26px;border-radius:6px;font-size:14px;">Open Advisor Dashboard</a>
                </div>
HTML;
            break;

        case 'commission_earned':
            $amount      = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $commType    = e_(ucfirst((string)($data['type'] ?? 'direct')));
            $level       = (int)($data['level'] ?? 0);
            $studentName = e_($data['student_name'] ?? '');
            $course      = e_($data['course_title'] ?? '');
            $earningsUrl = e_($data['earnings_url'] ?? (BASE_URL . '/advisor/earnings.php'));

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#16a34a;font-size:20px;">New Commission Credited: {$amount}</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Hello <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    Good news! A new <strong>{$commType}</strong> commission has been credited to your advisor account.
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:20px;">
                    <tr><td width="38%" style="color:#166534;">Commission Amount:</td><td><strong style="color:#16a34a;font-size:16px;">{$amount}</strong></td></tr>
                    <tr><td style="color:#166534;">Commission Type:</td><td>{$commType} (Level {$level})</td></tr>
                    <tr><td style="color:#166534;">Student:</td><td>{$studentName}</td></tr>
                    <tr><td style="color:#166534;">Course:</td><td>{$course}</td></tr>
                </table>
                <div style="text-align:center;">
                    <a href="{$earningsUrl}" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">View My Earnings Ledger</a>
                </div>
HTML;
            break;

        case 'payout_made':
            $payoutId   = e_((string)($data['payout_id'] ?? ''));
            $amount     = e_(isset($data['amount']) ? format_lkr($data['amount']) : '');
            $paidDate   = e_($data['paid_date'] ?? '');
            $reference  = e_($data['reference'] ?? '');
            $itemsCount = (int)($data['items_count'] ?? 1);
            $note       = e_($data['note'] ?? '');
            $payoutsUrl = e_($data['payouts_url'] ?? (BASE_URL . '/advisor/payouts.php'));

            $noteRow = $note !== ''
                ? '<tr><td style="color:#64748b;">Note:</td><td>' . $note . '</td></tr>'
                : '';

            $bodySection = <<<HTML
                <h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">Commission Payout Disbursed (#{$payoutId})</h2>
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Dear <strong>{$recipient}</strong>,</p>
                <p style="margin:0 0 16px;color:#334155;line-height:1.6;">
                    A commission payout has been processed to your account. Here is your payment summary:
                </p>
                <table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:20px;">
                    <tr><td width="40%" style="color:#64748b;">Payout Batch ID:</td><td><strong>#{$payoutId}</strong></td></tr>
                    <tr><td style="color:#64748b;">Total Paid:</td><td><strong style="color:#16a34a;font-size:16px;">{$amount}</strong></td></tr>
                    <tr><td style="color:#64748b;">Commissions Settled:</td><td>{$itemsCount} item(s)</td></tr>
                    <tr><td style="color:#64748b;">Payment Date:</td><td>{$paidDate}</td></tr>
                    <tr><td style="color:#64748b;">Bank Reference:</td><td><code>{$reference}</code></td></tr>
                    {$noteRow}
                </table>
                <div style="text-align:center;">
                    <a href="{$payoutsUrl}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:11px 24px;border-radius:6px;font-size:14px;">View Payout History</a>
                </div>
HTML;
            break;

        default:
            $customMessage = $data['body_html'] ?? nl2br(e_((string)($data['message'] ?? '')));
            $bodySection = <<<HTML
                <p style="margin:0 0 14px;color:#334155;line-height:1.6;">Hello <strong>{$recipient}</strong>,</p>
                <div style="color:#334155;line-height:1.6;font-size:14px;">{$customMessage}</div>
HTML;
            break;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$appName}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e2e8f0;">
                    <tr>
                        <td style="background-color:#0f172a;padding:20px 28px;text-align:left;">
                            <a href="{$baseUrl}" style="color:#ffffff;text-decoration:none;font-size:22px;font-weight:800;letter-spacing:0.5px;">
                                {$appName}
                            </a>
                            <span style="display:block;color:#94a3b8;font-size:12px;margin-top:2px;">Learning &amp; Advisor Network Platform</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            {$bodySection}
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;text-align:center;font-size:12px;color:#64748b;">
                            &copy; {$year} {$appName}. All rights reserved.<br>
                            This is an automated notification from <a href="{$baseUrl}" style="color:#2563eb;text-decoration:none;">{$baseUrl}</a>.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

/**
 * Render an HTML template and insert into `email_queue` (`status = 'queued'`)
 */
function queue_email(string $toEmail, ?int $toUserId, string $template, string $subject, array $data = []): bool
{
    $cleanEmail = trim($toEmail);
    if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
        error_log("queue_email skipped invalid email address: {$cleanEmail}");
        return false;
    }

    try {
        if ($toUserId !== null && $toUserId > 0 && empty($data['name'])) {
            $uStmt = db()->prepare('SELECT `full_name` FROM `users` WHERE `id` = :id LIMIT 1');
            $uStmt->execute([':id' => $toUserId]);
            $uName = $uStmt->fetchColumn();
            if ($uName) {
                $data['name'] = (string)$uName;
            }
        }

        $bodyHtml = render_email_template($template, $data);

        $sql = "INSERT INTO `email_queue` (
                    `to_email`, `to_user_id`, `template`, `subject`, `body_html`, `status`, `attempts`, `created_at`
                ) VALUES (
                    :to_email, :to_user_id, :template, :subject, :body_html, 'queued', 0, NOW()
                )";
        $stmt = db()->prepare($sql);
        return $stmt->execute([
            ':to_email'   => mb_substr($cleanEmail, 0, 190),
            ':to_user_id' => $toUserId,
            ':template'   => mb_substr(trim($template), 0, 60),
            ':subject'    => mb_substr(trim($subject), 0, 255),
            ':body_html'  => $bodyHtml,
        ]);
    } catch (PDOException $e) {
        error_log('queue_email DB error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Compatibility helper for password reset emails
 */
function send_platform_mail(string $toEmail, string $toName, string $subject, string $bodyHtml): bool
{
    return queue_email($toEmail, null, 'generic', $subject, [
        'name'      => $toName,
        'body_html' => $bodyHtml,
    ]);
}

/**
 * Dispatch queued emails from `email_queue` via PHPMailer over SMTP
 */
function send_queued_emails(int $limit = 25): array
{
    $pdo = db();
    $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0];

    if (!class_exists(PHPMailer::class)) {
        error_log('PHPMailer class not found. Run `composer require phpmailer/phpmailer` in project root.');
        return $stats;
    }

    $stmt = $pdo->prepare(
        "SELECT `id`, `to_email`, `to_user_id`, `template`, `subject`, `body_html`, `attempts`
         FROM `email_queue`
         WHERE `status` = 'queued' AND `attempts` < 3
         ORDER BY `id` ASC
         LIMIT :lim"
    );
    $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        return $stats;
    }

    $markSentStmt = $pdo->prepare(
        "UPDATE `email_queue`
         SET `status` = 'sent',
             `attempts` = `attempts` + 1,
             `error` = NULL,
             `sent_at` = NOW()
         WHERE `id` = :id"
    );

    $markRetryOrFailStmt = $pdo->prepare(
        "UPDATE `email_queue`
         SET `attempts` = :attempts,
             `status` = :status,
             `error` = :err
         WHERE `id` = :id"
    );

    foreach ($rows as $row) {
        $stats['processed']++;
        $queueId     = (int)$row['id'];
        $newAttempts = ((int)$row['attempts']) + 1;

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->Port       = (int)SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            if (defined('SMTP_ENCRYPTION') && SMTP_ENCRYPTION !== '') {
                $mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl'
                    ? PHPMailer::ENCRYPTION_SMTPS
                    : PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress((string)$row['to_email']);

            $mail->isHTML(true);
            $mail->Subject = (string)$row['subject'];
            $mail->Body    = (string)$row['body_html'];
            $mail->AltBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</tr>'], "\n", (string)$row['body_html'])));

            $mail->send();

            $markSentStmt->execute([':id' => $queueId]);
            $stats['sent']++;
        } catch (MailerException | Throwable $e) {
            $errorMsg  = mb_substr($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage(), 0, 255);
            $newStatus = ($newAttempts >= 3) ? 'failed' : 'queued';

            $markRetryOrFailStmt->execute([
                ':attempts' => $newAttempts,
                ':status'   => $newStatus,
                ':err'      => $errorMsg,
                ':id'       => $queueId,
            ]);

            error_log("Email Queue #{$queueId} attempt {$newAttempts}/3 failed ({$row['to_email']}): {$errorMsg}");
            $stats['failed']++;
        }
    }

    return $stats;
}