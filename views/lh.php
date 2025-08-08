<?php
require_once __DIR__ . '/../config/config.php';
$pdo = getDb();
$stmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
$settings = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require __DIR__ . '/../vendor/autoload.php'; // Đường dẫn tới autoload nếu dùng Composer

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    $to = $settings['email'] ?? '2211tt2029@mail.tdc.edu.vn';

    $mail = new PHPMailer(true);
    try {
        //Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'dangthixuan2272004@gmail.com';
        $mail->Password   = 'otyu zebp tbhq irpx';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        //Recipients
        $mail->setFrom('dangthixuan2272004@gmail.com', $name);
        $mail->addAddress($to);

        //Content
        $mail->isHTML(true);
        $mail->Subject = "Liên hệ từ $name";
        $mail->Body    = "<strong>Họ tên:</strong> $name<br><strong>Email:</strong> $email<br><strong>Nội dung:</strong><br>$message";

        $mail->send();
        echo '<div class="alert alert-success">Gửi liên hệ thành công!</div>';
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Gửi liên hệ thất bại: ' . $mail->ErrorInfo . '</div>';
    }
}
?>
<link rel="stylesheet" href="../css/contact.css">

<div class="contact-container">
  <h1>Liên hệ <?= htmlspecialchars($settings['site_name'] ?? 'BROCCOLI') ?></h1>
  <div class="contact-info">
    <p><strong>Địa chỉ:</strong> <?= htmlspecialchars($settings['address'] ?? '') ?></p>
    <p><strong>Email:</strong> <?= htmlspecialchars($settings['email'] ?? '') ?></p>
    <p><strong>Điện thoại:</strong> <?= htmlspecialchars($settings['phone_number'] ?? '') ?></p>
    <p><strong>Giờ hoạt động:</strong> <?= htmlspecialchars($settings['working_hours'] ?? '') ?></p>
    <p><strong>Facebook:</strong> <a href="<?= htmlspecialchars($settings['facebook_url'] ?? '#') ?>" target="_blank"><?= htmlspecialchars($settings['facebook_url'] ?? '') ?></a></p>
    <p><strong>Instagram:</strong> <a href="<?= htmlspecialchars($settings['instagram_url'] ?? '#') ?>" target="_blank"><?= htmlspecialchars($settings['instagram_url'] ?? '') ?></a></p>
    <p><strong>Thông tin giao hàng:</strong> <?= htmlspecialchars($settings['delivery_info'] ?? '') ?></p>
  </div>
  <form class="contact-form" method="post">
    <h2>Gửi tin nhắn cho chúng tôi</h2>
    <input type="text" name="name" placeholder="Họ tên" required>
    <input type="email" name="email" placeholder="Email" required>
    <textarea name="message" placeholder="Nội dung" rows="5" required></textarea>
    <button type="submit">Gửi liên hệ</button>
  </form>
</div>