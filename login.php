<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginInput = trim((string)($_POST['email'] ?? $_POST['username'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if ($loginInput === '' || $password === '') {
        $error = 'Барлық өрістерді толтырыңыз!';
    } else {
        $stmt = $pdo->prepare('SELECT id, username, password FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$loginInput]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, (string)$user['password'])) {
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_name']  = (string)$user['username'];
            $_SESSION['user_email'] = (string)$user['username'];

            header('Location: profile.php');
            exit;
        }

        $error = 'Логин/пошта немесе құпия сөз қате!';
    }
}
?>

<?php include 'header.php'; ?>

<div class="container" style="max-width: 450px; margin: 50px auto; background: white; padding: 30px; border-radius: 15px; box-shadow: 0 4px 15px rgba(233,30,99,0.08);">
    <h2 style="text-align: center; color: #ad1457; margin-bottom: 5px;">Кіру</h2>
    <p style="text-align: center; color: #777; font-size: 14px; margin-bottom: 25px;">Жеке кабинетіңізге кіріңіз</p>

    <?php if ($error !== ''): ?>
        <div style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 14px;">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div style="margin-bottom: 15px;">
            <label style="display: block; font-size: 13px; color: #555; margin-bottom: 5px;">Логин немесе электрондық пошта</label>
            <input type="text" name="email" placeholder="mail@example.com немесе ayala" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box;">
        </div>
        <div style="margin-bottom: 20px;">
            <label style="display: block; font-size: 13px; color: #555; margin-bottom: 5px;">Құпия сөз</label>
            <input type="password" name="password" placeholder="••••••••" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box;">
        </div>
        <button type="submit" style="width: 100%; background: #e91e63; color: white; border: none; padding: 12px; border-radius: 25px; font-weight: bold; cursor: pointer;">Кіру</button>
    </form>

    <p style="text-align: center; margin-top: 20px; font-size: 14px; color: #666;">
        Аккаунтыңыз жоқ па? <a href="register.php" style="color: #e91e63; text-decoration: none; font-weight: bold;">Тіркелу</a>
    </p>
</div>

<?php include 'footer.php'; ?>