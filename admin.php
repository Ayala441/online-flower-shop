<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php';

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatKzt(float $amount): string {
    return number_format($amount, 0, '.', ' ') . ' ₸';
}

// 1. CREATE (Жаңа гүл қосу)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_flower'])) {
    $name = trim((string)($_POST['name'] ?? ''));
    $price = trim((string)($_POST['price'] ?? ''));
    $image = trim((string)($_POST['image'] ?? ''));

    if ($name !== '' && $price !== '') {
        $stmt = $pdo->prepare("INSERT INTO flowers (name, price, image) VALUES (?, ?, ?)");
        $stmt->execute([$name, $price, $image]);
        header("Location: admin.php");
        exit;
    }
}

// 2. DELETE (Гүлді жою)
if (isset($_GET['delete'])) {
    $id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
    if ($id && $id > 0) {
        $stmt = $pdo->prepare("DELETE FROM flowers WHERE id = ?");
        $stmt->execute([$id]);
    }
    header("Location: admin.php");
    exit;
}

// Тапсырыс жеткізу күйін жаңарту (Курьер / Әкімші)
$allowedStatuses = [
    'Тапсырыс қабылданды',
    'Гүл шоғы дайындалуда',
    'Курьер жеткізуде',
    'Табысталды',
];
$orderNotice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {
    $orderId   = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $newStatus = trim((string)($_POST['delivery_status'] ?? ''));

    if (!empty($_POST['mark_delivered'])) {
        $newStatus = 'Табысталды';
    }

    if ($orderId && $orderId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        $updOrder = $pdo->prepare("UPDATE orders SET delivery_status = ? WHERE id = ?");
        $updOrder->execute([$newStatus, $orderId]);
        $label = ($newStatus === 'Табысталды') ? 'Табысталды ✅' : $newStatus;
        $orderNotice = "Тапсырыс күйі жаңартылды: {$label}";
    }
}

// 3. READ (Барлық гүлдерді көрсету)
$stmt = $pdo->query("SELECT * FROM flowers ORDER BY id DESC");
$flowers = $stmt->fetchAll();

// Тапсырыстарды алу
$orders = [];
$itemsByOrder = [];
try {
    $ordStmt = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 30");
    $orders = $ordStmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($orders)) {
        $ids = array_map(static fn($r) => (int)$r['id'], $orders);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $itStmt = $pdo->prepare("SELECT order_id, flower_title, quantity FROM order_items WHERE order_id IN ({$ph})");
        $itStmt->execute($ids);
        foreach ($itStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $itemsByOrder[(int)$row['order_id']][] = $row;
        }
    }
} catch (Throwable $ex) {
    $orders = [];
}
?>

<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <title>Әкімші панелі - CRUD және Жеткізу</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f9f9f9; color: #111827; }
        .container { max-width: 960px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .top-links { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px; }
        .top-links a { color: #ad1457; text-decoration: none; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: center; }
        th { background: #ad1457; color: white; }
        input, select, button { padding: 8px; margin: 5px 0; box-sizing: border-box; }
        form.flower-form input, form.flower-form button { width: 100%; }
        button { background: #ad1457; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        button:hover { background: #880e4f; }
        .btn-delete { background: #d32f2f; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; }
        .order-box { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 14px; margin-bottom: 12px; background: #fafafa; }
        .order-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; }
        .order-actions select { width: auto; margin: 0; }
        .order-actions button { width: auto; margin: 0; padding: 8px 12px; }
        .btn-delivered { background: #16a34a; }
        .btn-delivered:hover { background: #15803d; }
        .notice-ok { background: #dcfce7; color: #166534; padding: 10px 14px; border-radius: 6px; margin-bottom: 12px; font-weight: bold; }
    </style>
</head>
<body>
<div class="container">
    <div class="top-links">
        <a href="catalog.php">← Каталог</a>
        <a href="my_orders.php">Менің тапсырыстарым (трекинг) →</a>
    </div>

    <h2>🌸 Гүлдерді басқару (CRUD - 12-апта)</h2>

    <!-- Жаңа гүл қосу формасы (Create) -->
    <form method="POST" class="flower-form" style="background: #f1f1f1; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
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
            <td><?php echo (int)$flower['id']; ?></td>
            <td><img src="<?php echo e((string)$flower['image']); ?>" width="50" style="border-radius: 4px;"></td>
            <td><?php echo e((string)$flower['name']); ?></td>
            <td><?php echo e((string)$flower['price']); ?></td>
            <td>
                <a href="edit.php?id=<?php echo (int)$flower['id']; ?>" style="color: #1976d2; margin-right: 10px; text-decoration: none; font-weight: bold;">Өңдеу</a>
                <a href="admin.php?delete=<?php echo (int)$flower['id']; ?>" class="btn-delete" onclick="return confirm('Шын мәнінде жойғыңыз келе ме?')">Жою</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- Курьер / Әкімші: Тапсырыстарды жеткізу күйін басқару -->
    <h2 style="margin-top: 32px;">🚚 Тапсырыстар мен жеткізу күйі (Курьер / Админ)</h2>

    <?php if ($orderNotice !== ''): ?>
        <div class="notice-ok"><?php echo e($orderNotice); ?></div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>
        <p style="color: #6b7280;">Әзірге тапсырыстар жоқ.</p>
    <?php else: ?>
        <?php foreach ($orders as $ord): ?>
            <?php
                $oid       = (int)$ord['id'];
                $curStatus = (string)($ord['delivery_status'] ?? 'Тапсырыс қабылданды');
                $isDone    = ($curStatus === 'Табысталды' || $curStatus === 'Табысталды ✅');
                $oItems    = $itemsByOrder[$oid] ?? [];
                $itemNames = array_map(static fn($i) => (string)$i['flower_title'] . ' × ' . (int)$i['quantity'], $oItems);
            ?>
            <div class="order-box">
                <div>
                    <strong>№<?php echo e((string)$ord['order_number']); ?></strong> —
                    <?php echo e((string)$ord['customer_name']); ?> (<?php echo e((string)$ord['phone']); ?>) |
                    <strong><?php echo e(formatKzt((float)$ord['total_amount'])); ?></strong>
                </div>
                <div style="font-size: 13px; color: #4b5563; margin-top: 4px;">
                    Мекенжай: <?php echo e((string)$ord['delivery_address']); ?> |
                    Күні: <?php echo e((string)$ord['delivery_date']); ?> |
                    Күйі: <strong><?php echo e($isDone ? 'Табысталды ✅' : $curStatus); ?></strong>
                </div>
                <?php if (!empty($itemNames)): ?>
                    <div style="font-size: 12px; color: #6b7280; margin-top: 3px;">
                        Гүлдер: <?php echo e(implode(', ', $itemNames)); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="admin.php" class="order-actions">
                    <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                    <select name="delivery_status">
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?php echo e($st); ?>" <?php echo ($curStatus === $st) ? 'selected' : ''; ?>>
                                <?php echo e($st); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="update_order_status" value="1">Сақтау</button>
                    <button type="submit" name="mark_delivered" value="1" class="btn-delivered">Табысталды ✅</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>