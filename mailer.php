<?php
// Gmail SMTP sending (PHPMailer): registration email + custom messages.
// Every attempt is saved in email_logs (sent / failed / skipped).
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

function log_email(?int $studentId, string $to, string $subject, string $status, string $response): void {
    db()->prepare('INSERT INTO email_logs (student_id, recipient, subject, status, response) VALUES (?,?,?,?,?)')
        ->execute([$studentId, $to, mb_substr($subject, 0, 200), $status, mb_substr($response, 0, 2000)]);
}

function mail_settings(): array {
    return [
        'addr' => trim((string)cfg('mail.gmail_address', '')),
        'pass' => str_replace(' ', '', (string)cfg('mail.app_password', '')),
        'name' => (string)cfg('mail.sender_name', 'Registrar'),
    ];
}

function mail_configured(array $m): bool {
    return $m['addr'] !== '' && $m['pass'] !== '' && strpos($m['pass'], 'PASTE_') !== 0;
}

function make_mailer(array $m, bool $keepAlive = false): PHPMailer {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host          = 'smtp.gmail.com';
    $mail->SMTPAuth      = true;
    $mail->Username      = $m['addr'];
    $mail->Password      = $m['pass'];
    $mail->SMTPSecure    = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port          = 587;
    $mail->CharSet       = 'UTF-8';
    $mail->Timeout       = 20;
    $mail->SMTPKeepAlive = $keepAlive;
    $mail->setFrom($m['addr'], $m['name']);
    $mail->addReplyTo($m['addr'], $m['name']);
    $mail->isHTML(true);
    return $mail;
}

// Replace {name}, {student_id}, {course}, {year} with the student's own details
function fill_placeholders(string $text, array $s): string {
    return strtr($text, [
        '{name}'       => $s['full_name'],
        '{student_id}' => $s['student_id'],
        '{course}'     => $s['course'],
        '{year}'       => ordinal((int)$s['year_level']) . ' Year',
    ]);
}

// ---------- Registration email (used by student_form.php and student_view.php) ----------
function send_registration_email(array $s): array {
    $studentId = isset($s['id']) ? (int)$s['id'] : null;
    $to      = $s['email'];
    $school  = cfg('app.school');
    $subject = 'Welcome to ' . $school . ', ' . $s['full_name'];
    $m = mail_settings();

    if (!mail_configured($m)) {
        log_email($studentId, $to, $subject, 'skipped', 'Gmail address / app password not set in config.php');
        return ['status' => 'skipped'];
    }

    $html = '<p>Hello ' . e($s['full_name']) . ',</p>'
          . '<p>You are now registered at ' . e($school) . '. Here are your details:</p>'
          . '<ul>'
          . '<li>Student ID: ' . e($s['student_id']) . '</li>'
          . '<li>Course: ' . e($s['course']) . '</li>'
          . '<li>Year level: ' . e(ordinal((int)$s['year_level'])) . ' Year</li>'
          . '</ul>'
          . '<p>If anything is incorrect, please contact the Registrar\'s office.</p>'
          . '<p>Thank you,<br>' . e($m['name']) . '</p>';
    $text = "Hello {$s['full_name']},\n\nYou are now registered at {$school}.\n"
          . "Student ID: {$s['student_id']}\nCourse: {$s['course']}\nYear level: " . (int)$s['year_level'] . "\n\n"
          . "If anything is incorrect, please contact the Registrar's office.\n\nThank you,\n{$m['name']}";

    $mail = null;
    try {
        $mail = make_mailer($m);
        $mail->addAddress($to, $s['full_name']);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $text;
        $mail->send();
        log_email($studentId, $to, $subject, 'sent', 'Sent via Gmail SMTP');
        return ['status' => 'sent'];
    } catch (\Throwable $ex) {
        $err = ($mail && $mail->ErrorInfo) ? $mail->ErrorInfo : $ex->getMessage();
        log_email($studentId, $to, $subject, 'failed', $err);
        return ['status' => 'failed'];
    }
}

// ---------- Custom messages (used by send_message.php) ----------
// $students = rows from the students table. Returns ['sent'=>n, 'failed'=>n, 'skipped'=>n]
function send_custom_messages(array $students, string $subjectTpl, string $bodyTpl): array {
    $m = mail_settings();
    $school = cfg('app.school');
    $count = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

    if (!mail_configured($m)) {
        foreach ($students as $s) {
            log_email(isset($s['id']) ? (int)$s['id'] : null, $s['email'], fill_placeholders($subjectTpl, $s), 'skipped', 'Gmail address / app password not set in config.php');
            $count['skipped']++;
        }
        return $count;
    }

    try {
        $mail = make_mailer($m, true);   // keep one connection open for all messages
    } catch (\Throwable $ex) {
        foreach ($students as $s) {
            log_email(isset($s['id']) ? (int)$s['id'] : null, $s['email'], fill_placeholders($subjectTpl, $s), 'failed', $ex->getMessage());
            $count['failed']++;
        }
        return $count;
    }

    foreach ($students as $s) {
        $id      = isset($s['id']) ? (int)$s['id'] : null;
        $subject = fill_placeholders($subjectTpl, $s);
        $body    = fill_placeholders($bodyTpl, $s);
        $html = '<p>Hello ' . e($s['full_name']) . ',</p>'
              . '<div>' . nl2br(e($body)) . '</div>'
              . '<p>Thank you,<br>' . e($m['name']) . '<br>' . e($school) . '</p>';
        $text = "Hello {$s['full_name']},\n\n{$body}\n\nThank you,\n{$m['name']}\n{$school}";
        try {
            $mail->clearAddresses();
            $mail->addAddress($s['email'], $s['full_name']);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text;
            $mail->send();
            log_email($id, $s['email'], $subject, 'sent', 'Custom message via Gmail SMTP');
            $count['sent']++;
        } catch (\Throwable $ex) {
            $err = $mail->ErrorInfo ?: $ex->getMessage();
            log_email($id, $s['email'], $subject, 'failed', $err);
            $count['failed']++;
            try { $mail->smtpClose(); } catch (\Throwable $e2) {}   // reconnect on the next one
        }
    }
    try { $mail->smtpClose(); } catch (\Throwable $e3) {}
    return $count;
}