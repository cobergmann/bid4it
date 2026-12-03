<?php

require_once __DIR__ . '/vendor/autoload.php';

// Send a stored notification to the Mailpit test inbox
function send_notification_email(PDO $pdo, int $notificationId)
{
    // 1. Find the notification and recipient email
    $query = <<<SQL
        SELECT n.notificationTitle,
               n.notificationMessage,
               n.deliveredAt,
               u.email
        FROM Notification n
        JOIN User u ON u.userId = n.userId
        WHERE n.notificationId = ?
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$notificationId]);
    $notification = $stmt->fetch(PDO::FETCH_ASSOC);

    // Do not send missing or already delivered notifications
    if (!$notification || $notification['deliveredAt'] !== null) {
        return;
    }

    // 2. Configure PHPMailer for local Mailpit
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = '127.0.0.1';
    $mail->Port = 1025;
    $mail->SMTPAuth = false;
    $mail->SMTPAutoTLS = false;
    $mail->SMTPSecure = '';

    // 3. Prepare the email
    $mail->CharSet = 'UTF-8';

    $mail->setFrom('notifications@bid4it.test', 'bid4it');
    $mail->addAddress($notification['email']);

    $mail->Subject = $notification['notificationTitle'];
    $mail->Body = $notification['notificationMessage'];
    $mail->isHTML(false);

    // 4. Send the email to Mailpit
    $mail->send();

    // 5. Record successful SMTP handoff
    $query = <<<SQL
        UPDATE Notification
        SET deliveredAt = NOW()
        WHERE notificationId = ?
          AND deliveredAt IS NULL
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$notificationId]);
}
