<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'header.php';
include 'db.php';

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function parseFlowerPrice($priceValue): float {
    if (is_int($priceValue) || is_float($priceValue)) {
        return (float)$priceValue;
    }
    $cleaned = preg_replace('/[^\d.]/', '', str_replace(',', '.', (string)$priceValue));
    return $cleaned !== '' ? (float)$cleaned : 0.0;
}

function formatKzt(float $amount): string {
    return number_format($amount, 0, '.', ' ') . ' ₸';
}

$kzMonthsShort = [
    1  => 'қаң',
    2  => 'ақп',
    3  => 'нау',
    4  => 'сәу',
    5  => 'мам',
    6  => 'мау',
    7  => 'шіл',
    8  => 'там',
    9  => 'қыр',
    10 => 'қаз',
    11 => 'қар',
    12 => 'жел',
];

$todayTs    = time();
$tomorrowTs = strtotime('+1 day');
$todayDate  = date('Y-m-d', $todayTs);
$tomDate    = date('Y-m-d', $tomorrowTs);

// Рұқсат етілген жеткізу күндері: тек «Бүгін» және «Ертең» (екеуі де тегін)
$allowedDeliveryDates = [
    $todayDate => [
        'label'     => 'Бүгін',
        'sub_label' => (int)date('j', $todayTs) . ' ' . ($kzMonthsShort[(int)date('n', $todayTs)] ?? ''),
        'fee'       => 0.0,
        'fee_text'  => 'Тегін',
    ],
    $tomDate => [
        'label'     => 'Ертең',
        'sub_label' => (int)date('j', $tomorrowTs) . ' ' . ($kzMonthsShort[(int)date('n', $tomorrowTs)] ?? ''),
        'fee'       => 0.0,
        'fee_text'  => 'Тегін',
    ],
];

$userId    = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$sessionId = session_id();
$noticeHtml = '';

// Себетті сәйкестендіру шарты (тіркелген қолданушы немесе ағымдағы сессия)
if ($userId !== null) {
    $ownerWhere = "(c.user_id = :user_id OR c.session_id = :session_id)";
    $ownerParams = [
        ':user_id'    => $userId,
        ':session_id' => $sessionId,
    ];
} else {
    $ownerWhere = "c.session_id = :session_id";
    $ownerParams = [
        ':session_id' => $sessionId,
    ];
}

// $_POST әрекеттерін өңдеу: санын өзгерту, жеткізу күнін ауыстыру, жолды өшіру, себетті тазарту
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_item') {
        $itemIdRaw  = filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT);
        $qtyRaw     = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $newDate    = trim((string)($_POST['delivery_date'] ?? $todayDate));

        if (!$itemIdRaw || $itemIdRaw <= 0) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;'>Себет жолы табылмады.</div>";
        } elseif ($qtyRaw === false || $qtyRaw < 1 || $qtyRaw > 50) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;'>Саны 1-ден 50-ге дейін болуы керек.</div>";
        } elseif (!isset($allowedDeliveryDates[$newDate])) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;'>Жеткізу күнін «Бүгін» немесе «Ертең» етіп таңдаңыз.</div>";
        } else {
            if ($userId !== null) {
                $updStmt = $pdo->prepare(
                    "UPDATE cart_items
                     SET quantity = :qty, delivery_date = :d_date, user_id = COALESCE(user_id, :user_id)
                     WHERE id = :id AND (user_id = :user_id_chk OR session_id = :session_id)"
                );
                $updStmt->execute([
                    ':qty'          => (int)$qtyRaw,
                    ':d_date'       => $newDate,
                    ':user_id'      => $userId,
                    ':id'           => (int)$itemIdRaw,
                    ':user_id_chk'  => $userId,
                    ':session_id'   => $sessionId,
                ]);
            } else {
                $updStmt = $pdo->prepare(
                    "UPDATE cart_items
                     SET quantity = :qty, delivery_date = :d_date
                     WHERE id = :id AND session_id = :session_id"
                );
                $updStmt->execute([
                    ':qty'        => (int)$qtyRaw,
                    ':d_date'     => $newDate,
                    ':id'         => (int)$itemIdRaw,
                    ':session_id' => $sessionId,
                ]);
            }

            if ($updStmt->rowCount() > 0) {
                $dLabel = $allowedDeliveryDates[$newDate]['label'];
                $noticeHtml = "<div style='background:#d4edda;color:#155724;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Себет жаңартылды: саны <b>" . (int)$qtyRaw . "</b>, жеткізу — <b>" . e($dLabel) . " (Тегін)</b>.</div>";
            }
        }
    } elseif ($action === 'remove_item') {
        $itemIdRaw = filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT);
        if ($itemIdRaw && $itemIdRaw > 0) {
            if ($userId !== null) {
                $delStmt = $pdo->prepare(
                    "DELETE FROM cart_items
                     WHERE id = :id AND (user_id = :user_id OR session_id = :session_id)"
                );
                $delStmt->execute([
                    ':id'         => (int)$itemIdRaw,
                    ':user_id'    => $userId,
                    ':session_id' => $sessionId,
                ]);
            } else {
                $delStmt = $pdo->prepare(
                    "DELETE FROM cart_items
                     WHERE id = :id AND session_id = :session_id"
                );
                $delStmt->execute([
                    ':id'         => (int)$itemIdRaw,
                    ':session_id' => $sessionId,
                ]);
            }
            $noticeHtml = "<div style='background:#fff3cd;color:#664d03;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Тауар себеттен алынды.</div>";
        }
    } elseif ($action === 'clear_cart') {
        if ($userId !== null) {
            $clrStmt = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :user_id OR session_id = :session_id");
            $clrStmt->execute([
                ':user_id'    => $userId,
                ':session_id' => $sessionId,
            ]);
        } else {
            $clrStmt = $pdo->prepare("DELETE FROM cart_items WHERE session_id = :session_id");
            $clrStmt->execute([':session_id' => $sessionId]);
        }
        $noticeHtml = "<div style='background:#fff3cd;color:#664d03;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Себет тазартылды.</div>";
    }
}

// Себеттегі гүлдерді алу
$sqlCart = "
    SELECT c.id AS cart_item_id,
           c.flower_id,
           c.quantity,
           c.delivery_date,
           f.name,
           f.price,
           f.image,
           f.category
    FROM cart_items c
    INNER JOIN flowers f ON f.id = c.flower_id
    WHERE {$ownerWhere}
    ORDER BY c.id DESC
";
$cartStmt = $pdo->prepare($sqlCart);
$cartStmt->execute($ownerParams);
$cartRows = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

$totalQty      = 0;
$flowersTotal  = 0.0;
$deliveryTotal = 0.0; // Бүгін және ертең жеткізу тегін

foreach ($cartRows as &$row) {
    $qty          = max(1, (int)$row['quantity']);
    $unitPrice    = parseFlowerPrice($row['price']);
    $lineSubtotal = $unitPrice * $qty;

    $dKey = (string)($row['delivery_date'] ?? '');
    if (!isset($allowedDeliveryDates[$dKey])) {
        $dKey = $todayDate;
    }

    $row['qty_clean']     = $qty;
    $row['unit_price']    = $unitPrice;
    $row['line_subtotal'] = $lineSubtotal;
    $row['delivery_key']  = $dKey;
    $row['delivery_info'] = $allowedDeliveryDates[$dKey];

    $totalQty     += $qty;
    $flowersTotal += $lineSubtotal;
}
unset($row);

$grandTotal = $flowersTotal + $deliveryTotal;
?>

<style>
.cart-wrap {
    max-width: 780px;
    margin: 20px auto 48px;
    padding: 0 14px;
}
.cart-top-link {
    display: inline-block;
    margin-bottom: 14px;
    color: #111827;
    text-decoration: none;
    font-weight: 700;
    font-size: 14px;
}
.cart-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    padding: 18px;
    margin-bottom: 14px;
}
.cart-item-top {
    display: flex;
    gap: 14px;
    align-items: flex-start;
}
.cart-item-img {
    width: 92px;
    height: 92px;
    object-fit: cover;
    border-radius: 12px;
    flex-shrink: 0;
    border: 1px solid #f1f5f9;
}
.cart-item-body {
    flex: 1;
    min-width: 0;
}
.cart-item-title {
    margin: 0 0 4px;
    font-size: 17px;
    font-weight: 700;
    color: #111827;
}
.cart-item-title a {
    color: inherit;
    text-decoration: none;
}
.cart-item-title a:hover {
    color: #ad1457;
}
.cart-controls-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #f1f5f9;
}
.cart-field label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: #6b7280;
    margin-bottom: 4px;
}
.cart-field input[type="number"],
.cart-field select {
    padding: 7px 10px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 13px;
    background: #fff;
}
.btn-cart-save {
    background: #1565c0;
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}
.btn-cart-remove {
    background: #fee2e2;
    color: #b91c1c;
    border: none;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}
.cart-summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 7px 0;
    font-size: 14px;
    color: #374151;
}
.cart-summary-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 12px;
    margin-top: 8px;
    border-top: 1px solid #e5e7eb;
    font-size: 19px;
    font-weight: 800;
    color: #111827;
}
.cart-actions-bar {
    display: flex;
    gap: 12px;
    margin-top: 16px;
    flex-wrap: wrap;
}
.btn-checkout-main {
    flex: 1;
    min-width: 200px;
    text-align: center;
    background: #1ea852;
    color: #fff;
    text-decoration: none;
    padding: 13px 16px;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 700;
}
.btn-clear-cart {
    background: #f3f4f6;
    color: #374151;
    border: 1px solid #d1d5db;
    padding: 13px 14px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}
</style>

<div class="cart-wrap">
    <a href="catalog.php" class="cart-top-link">← Каталогқа оралу</a>

    <div class="cart-card" style="padding: 16px 18px;">
        <h2 style="margin: 0 0 4px; font-size: 22px; color: #111827;">🛒 Себет</h2>
        <p style="margin: 0; font-size: 13px; color: #6b7280;">
            Жеткізу күндері: <b>Бүгін</b> және <b>Ертең</b> — екеуі де тегін.
        </p>
    </div>

    <?php echo $noticeHtml; ?>

    <?php if (empty($cartRows)): ?>
        <div class="cart-card" style="text-align: center; padding: 36px 20px;">
            <p style="margin: 0 0 14px; font-size: 16px; color: #4b5563;">Себетіңіз әзірге бос.</p>
            <a href="catalog.php" style="display: inline-block; background: #ad1457; color: #fff; text-decoration: none; padding: 11px 20px; border-radius: 10px; font-weight: 700; font-size: 14px;">
                Гүлдер каталогына өту
            </a>
        </div>
    <?php else: ?>
        <?php foreach ($cartRows as $item): ?>
            <?php
                $itemImg   = !empty($item['image']) ? (string)$item['image'] : 'images/roza.jpg';
                $dInfo     = $item['delivery_info'];
                $dFormatted = date('d.m.Y', strtotime($item['delivery_key']));
            ?>
            <div class="cart-card">
                <div class="cart-item-top">
                    <a href="product.php?id=<?php echo (int)$item['flower_id']; ?>">
                        <img src="<?php echo e($itemImg); ?>" alt="<?php echo e($item['name']); ?>" class="cart-item-img">
                    </a>
                    <div class="cart-item-body">
                        <h3 class="cart-item-title">
                            <a href="product.php?id=<?php echo (int)$item['flower_id']; ?>">
                                <?php echo e($item['name']); ?>
                            </a>
                        </h3>
                        <?php if (!empty($item['category'])): ?>
                            <div style="font-size: 12px; color: #ad1457; font-weight: 600; margin-bottom: 4px;">
                                <?php echo e($item['category']); ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size: 14px; color: #4b5563;">
                            Бағасы: <b><?php echo e(formatKzt($item['unit_price'])); ?></b>
                            • Жеткізу: <b style="color: #15803d;"><?php echo e($dInfo['label']); ?> (<?php echo e($dFormatted); ?>) — Тегін</b>
                        </div>
                        <div style="font-size: 16px; font-weight: 800; color: #111827; margin-top: 6px;">
                            Аралық сома: <?php echo e(formatKzt($item['line_subtotal'])); ?>
                        </div>
                    </div>
                </div>

                <div class="cart-controls-grid">
                    <form method="POST" action="cart.php" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; flex: 1;">
                        <input type="hidden" name="action" value="update_item">
                        <input type="hidden" name="cart_item_id" value="<?php echo (int)$item['cart_item_id']; ?>">

                        <div class="cart-field">
                            <label for="qty_<?php echo (int)$item['cart_item_id']; ?>">Саны</label>
                            <input type="number" id="qty_<?php echo (int)$item['cart_item_id']; ?>"
                                   name="quantity" min="1" max="50"
                                   value="<?php echo (int)$item['qty_clean']; ?>" style="width: 74px;">
                        </div>

                        <div class="cart-field">
                            <label for="date_<?php echo (int)$item['cart_item_id']; ?>">Жеткізу күні</label>
                            <select id="date_<?php echo (int)$item['cart_item_id']; ?>" name="delivery_date">
                                <?php foreach ($allowedDeliveryDates as $dVal => $dOpt): ?>
                                    <option value="<?php echo e($dVal); ?>" <?php echo ($dVal === $item['delivery_key']) ? 'selected' : ''; ?>>
                                        <?php echo e($dOpt['label']); ?> (<?php echo e($dOpt['sub_label']); ?>) — Тегін
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn-cart-save">Сақтау</button>
                    </form>

                    <form method="POST" action="cart.php" onsubmit="return confirm('Бұл гүлді себеттен өшіресіз бе?');">
                        <input type="hidden" name="action" value="remove_item">
                        <input type="hidden" name="cart_item_id" value="<?php echo (int)$item['cart_item_id']; ?>">
                        <button type="submit" class="btn-cart-remove">Өшіру</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Қорытынды есеп және тапсырысты рәсімдеуге өту -->
        <div class="cart-card">
            <div class="cart-summary-row">
                <span>Гүлдер саны:</span>
                <b><?php echo (int)$totalQty; ?> дана</b>
            </div>
            <div class="cart-summary-row">
                <span>Гүлдер құны:</span>
                <b><?php echo e(formatKzt($flowersTotal)); ?></b>
            </div>
            <div class="cart-summary-row">
                <span>Жеткізу (Бүгін / Ертең):</span>
                <b style="color: #15803d;">Тегін (0 ₸)</b>
            </div>
            <div class="cart-summary-total">
                <span>Жалпы төлем:</span>
                <span><?php echo e(formatKzt($grandTotal)); ?></span>
            </div>

            <div class="cart-actions-bar">
                <a href="checkout.php" class="btn-checkout-main">
                    Тапсырысты рәсімдеу →
                </a>

                <form method="POST" action="cart.php" onsubmit="return confirm('Себетті толық тазартасыз ба?');">
                    <input type="hidden" name="action" value="clear_cart">
                    <button type="submit" class="btn-clear-cart">Себетті тазарту</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>