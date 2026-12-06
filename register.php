<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username        = trim((string)($_POST['email'] ?? $_POST['username'] ?? $_POST['name'] ?? ''));
    $password        = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($username === '' || $password === '' || $confirmPassword === '') {
        $error = 'Барлық өрістерді толтыру міндетті!';
    } elseif ($password !== $confirmPassword) {
        $error = 'Құпия сөздер сәйкес келмейді!';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);

        if ($stmt->rowCount() > 0) {
            $error = 'Бұл логин/пошта бойынша аккаунт бұрын тіркелген!';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $insertStmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
            if ($insertStmt->execute([$username, $hashedPassword])) {
                $success = 'Тіркелу сәтті өтті! Енді кіру бетінен кіре аласыз.';
            } else {
                $error = 'Қате орын алды, қайта көріңіз.';
            }
        }
    }
}
?>

<?php include 'header.php'; ?>

<div class="container" style="max-width: 450px; margin: 40px auto; background: white; padding: 30px; border-radius: 15px; box-shadow: 0 4px 15px rgba(233,30,99,0.08);">
    <h2 style="text-align: center; color: #ad1457; margin-bottom: 5px;">Тіркелу</h2>
    <p style="text-align: center; color: #777; font-size: 14px; margin-bottom: 25px;">Жаңа аккаунт ашыңыз</p>

    <?php if ($error !== ''): ?>
        <div style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 14px;"><?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div style="background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 14px;"><?php echo e($success); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div style="margin-bottom: 12px;">
            <label style="display: block; font-size: 13px; color: #555; margin-bottom: 5px;">Логин немесе электрондық пошта</label>
            <input type="text" name="email" placeholder="mail@example.com немесе ayala" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box;">
        </div>
        <div style="margin-bottom: 12px;">
            <label style="display: block; font-size: 13px; color: #555; margin-bottom: 5px;">Құпия сөз</label>
            <input type="password" name="password" placeholder="••••••••" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box;">
        </div>
        <div style="margin-bottom: 20px;">
            <label style="display: block; font-size: 13px; color: #555; margin-bottom: 5px;">Құпия сөзді қайталаңыз</label>
            <input type="password" name="confirm_password" placeholder="••••••••" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box;">
        </div>
        <button type="submit" style="width: 100%; background: #e91e63; color: white; border: none; padding: 12px; border-radius: 25px; font-weight: bold; cursor: pointer;">Тіркелу</button>
    </form>

    <p style="text-align: center; margin-top: 20px; font-size: 14px; color: #666;">
        Аккаунтыңыз бар ма? <a href="login.php" style="color: #e91e63; text-decoration: none; font-weight: bold;">Кіру</a>
    </p>
</div>

<?php include 'footer.php'; ?>