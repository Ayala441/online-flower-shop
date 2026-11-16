<?php
include 'db.php';

// 1. CREATE (Жаңа гүл қосу)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_flower'])) {
    $name = trim($_POST['name']);
    $price = trim($_POST['price']);
    $image = trim($_POST['image']);

    if (!empty($name) && !empty($price)) {
        // Prepared statements арқылы SQL инъекциясынан қорғану
        $stmt = $pdo->prepare("INSERT INTO flowers (name, price, image) VALUES (?, ?, ?)");
        $stmt->execute([$name, $price, $image]);
        header("Location: admin.php");
        exit;
    }
}

// 2. DELETE (Жою)
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM flowers WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: admin.php");
    exit;
}

// 3. READ (Барлық гүлдерді көрсету)
$stmt = $pdo->query("SELECT * FROM flowers");
$flowers = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <title>Әкімші панелі - CRUD</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f9f9f9; }
        .container { max-width: 900px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: center; }
        th { background: #ad1457; color: white; }
        input, button { padding: 8px; margin: 5px 0; width: 100%; box-sizing: border-box; }
        button { background: #ad1457; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        button:hover { background: #880e4f; }
        .btn-delete { background: #d32f2f; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; }
    </style>
</head>
<body>
<div class="container">
    <h2>🌸 Гүлдерді басқару (CRUD - 12-апта)</h2>
    
    <!-- Жаңа гүл қосу формасы (Create) -->
    <form method="POST" style="background: #f1f1f1; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        <h3>Жаңа гүл қосу</h3>
        <input type="text" name="name" placeholder="Гүл атауы" required>
        <input type="text" name="price" placeholder="Бағасы (мысалы: 15 000 ₸)" required>
        <input type="text" name="image" placeholder="Сурет жолы (мысалы: images/roza.jpg)" required>
        <button type="submit" name="add_flower">Қосу</button>
    </form>

    <!-- Гүлдер тізімі (Read) -->
    <h3>Гүлдер тізімі</h3>
    <table>
        <tr>
            <th>ID</th>
            <th>Сурет</th>
            <th>Атауы</th>
            <th>Бағасы</th>
            <th>Әрекет</th>
        </tr>
        <?php foreach ($flowers as $flower): ?>
        <tr>
            <td><?php echo $flower['id']; ?></td>
            <td><img src="<?php echo htmlspecialchars($flower['image']); ?>" width="50" style="border-radius: 4px;"></td>
            <td><?php echo htmlspecialchars($flower['name']); ?></td>
            <td><?php echo htmlspecialchars($flower['price']); ?></td>
            <td>
                <a href="edit.php?id=<?php echo $flower['id']; ?>" style="color: #1976d2; margin-right: 10px; text-decoration: none; font-weight: bold;">Өңдеу</a>
                <a href="admin.php?delete=<?php echo $flower['id']; ?>" class="btn-delete" onclick="return confirm('Шын мәнінде жойғыңыз келе ме?')">Жою</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>