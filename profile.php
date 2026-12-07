<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Бетті қорғау: егер қолданушы кірмеген болса, login.php бетіне бағыттау
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userName = htmlspecialchars((string)($_SESSION['user_name'] ?? 'Пайдаланушы'), ENT_QUOTES, 'UTF-8');
$userEmail = htmlspecialchars((string)($_SESSION['user_email'] ?? ''), ENT_QUOTES, 'UTF-8');
?>

<?php include 'header.php'; ?>

<div class="container" style="max-width: 600px; margin: 50px auto; background: white; padding: 35px; border-radius: 16px; box-shadow: 0 4px 15px rgba(233,30,99,0.08); text-align: center;">
    <h2 style="color: #ad1457; margin-bottom: 8px;">Қош келдіңіз, <?php echo $userName; ?>! 🌸</h2>
    <p style="color: #666; font-size: 14px; margin-bottom: 20px;">Аккаунт: <b><?php echo $userEmail; ?></b></p>
    
    <div style="background: #fdf2f6; border-radius: 12px; padding: 15px; margin-bottom: 25px; color: #555; font-size: 14px;">
        Сіз жүйеге сәтті кірдіңіз. Жеке кабинетіңізден тапсырыстар күйін бақылай аласыз немесе жаңа гүл шоғын таңдай аласыз.
    </div>

    <div style="display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; margin-bottom: 25px;">
        <a href="catalog.php" style="background: #e91e63; color: white; padding: 11px 22px; text-decoration: none; border-radius: 25px; font-weight: bold; font-size: 14px;">
            💐 Гүлдер каталогы
        </a>
        <a href="my_orders.php" style="background: #1565c0; color: white; padding: 11px 22px; text-decoration: none; border-radius: 25px; font-weight: bold; font-size: 14px;">
            📦 Менің тапсырыстарым
        </a>
    </div>
    
    <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
    
    <a href="logout.php" style="color: #d32f2f; text-decoration: none; font-size: 14px; font-weight: bold;">
        Жүйеден шығу (Logout) →
    </a>
</div>

<?php include 'footer.php'; ?>