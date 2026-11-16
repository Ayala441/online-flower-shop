<?php
include 'db.php';

$id = isset($_GET['id']) ? $_GET['id'] : null;

if (!$id) {
    header("Location: admin.php");
    exit;
}

// Егер форма жіберілсе (Өңдеуді сақтау)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $price = trim($_POST['price']);
    $image = trim($_POST['image']);

    if (!empty($name) && !empty($price)) {
        // Prepared statements қолданып жаңарту (SQL инъекциясынан қорғау)
        $stmt = $pdo->prepare("UPDATE flowers SET name = ?, price = ?, image = ? WHERE id = ?");
        $stmt->execute([$name, $price, $image, $id]);
        header("Location: admin.php");
        exit;
    }
}

// Базадан өңделетін гүлдің мәліметін алу
$stmt = $pdo->prepare("SELECT * FROM flowers WHERE id = ?");
$stmt->execute([$id]);
$flower = $stmt->fetch();

if (!$flower) {
    echo "Гүл табылмады!";
    exit;
}
?>

<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <title>Гүлді өңдеу</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 50px; background: #f9f9f9; }
        .container { max-width: 400px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        input, button { padding: 10px; margin: 8px 0; width: 100%; box-sizing: border-box; }
        button { background: #1976d2; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body>
<div class="container">
    <h2>Гүл мәліметін өңдеу</h2>
    <form method="POST">
        <label>Гүл атауы:</label>
        <input type="text" name="name" value="<?php echo htmlspecialchars($flower['name']); ?>" required>
        
        <label>Бағасы:</label>
        <input type="text" name="price" value="<?php echo htmlspecialchars($flower['price']); ?>" required>
        
        <label>Сурет жолы:</label>
        <input type="text" name="image" value="<?php echo htmlspecialchars($flower['image']); ?>" required>
        
        <button type="submit">Өзгерістерді сақтау</button>
    </form>
    <br>
    <a href="admin.php">← Артқа қайту</a>
</div>
</body>
</html>