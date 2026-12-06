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

if ($userId !== null) {
    $ownerWhere  = "(c.user_id = :user_id OR c.session_id = :session_id)";
    $ownerParams = [
        ':user_id'    => $userId,
        ':session_id' => $sessionId,
    ];
} else {
    $ownerWhere  = "c.session_id = :session_id";
    $ownerParams = [
        ':session_id' => $sessionId,
    ];
}

// Себеттегі тауарларды оқу
$sqlCart = "
    SELECT c.id AS cart_item_id,
           c.flower_id,
           c.quantity,
           c.delivery_date,
           f.name,
           f.price,
           f.image
    FROM cart_items c
    INNER JOIN flowers f ON f.id = c.flower_id
    WHERE {$ownerWhere}
    ORDER BY c.id DESC
";
$cartStmt = $pdo->prepare($sqlCart);
$cartStmt->execute($ownerParams);
$cartRows = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

$totalQty     = 0;
$flowersTotal = 0.0;
$defaultDate  = $todayDate;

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

if (!empty($cartRows)) {
    $defaultDate = $cartRows[0]['delivery_key'];
}

$deliveryFee = 0.0; // Бүгін және ертең жеткізу тегін
$grandTotal  = $flowersTotal + $deliveryFee;

// Форма мәндері
$customerName    = trim((string)($_SESSION['user_name'] ?? ''));
$phone           = '';
$deliveryAddress = '';
$selectedDate    = $defaultDate;
$paymentMethod   = 'card';
$cardLast4       = '';
$errorHtml       = '';
$createdOrder    = null;
$createdItems    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'place_order') {
    $customerName    = trim((string)($_POST['customer_name'] ?? ''));
    $phone           = trim((string)($_POST['phone'] ?? ''));
    $deliveryAddress = trim((string)($_POST['delivery_address'] ?? ''));
    $selectedDate    = trim((string)($_POST['delivery_date'] ?? $todayDate));
    $paymentMethod   = 'card';
    $cardInput       = trim((string)($_POST['card_last4'] ?? ''));
    $cardDigitsOnly  = preg_replace('/\D+/', '', $cardInput);

    if (empty($cartRows)) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Себет бос. Тапсырыс рәсімдеу үшін алдымен гүл таңдаңыз.</div>";
    } elseif ($customerName === '' || mb_strlen($customerName) < 2 || mb_strlen($customerName) > 120) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Аты-жөніңізді дұрыс енгізіңіз (2–120 таңба).</div>";
    } elseif (!preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Телефон нөмірін дұрыс форматта енгізіңіз (мысалы: +7 707 555 12 34).</div>";
    } elseif ($deliveryAddress === '' || mb_strlen($deliveryAddress) < 5 || mb_strlen($deliveryAddress) > 500) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Жеткізу мекенжайын толық көрсетіңіз.</div>";
    } elseif (!isset($allowedDeliveryDates[$selectedDate])) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Жеткізу күнін «Бүгін» немесе «Ертең» етіп таңдаңыз.</div>";
    } elseif (strlen($cardDigitsOnly) < 4) {
        $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Банк картасының соңғы 4 цифрын енгізіңіз (мысалы: 4242).</div>";
    } else {
        $last4Clean     = substr($cardDigitsOnly, -4);
        $orderNumber    = 'ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $paymentStatus  = 'Төленді';
        $deliveryStatus = 'Тапсырыс қабылданды';
        $courierName    = 'Арман С. (+7 707 555 12 34)';

        try {
            $pdo->beginTransaction();

            $insOrder = $pdo->prepare(
                "INSERT INTO orders (
                    order_number, user_id, customer_name, phone, delivery_address,
                    delivery_date, payment_method, card_last4, payment_status,
                    delivery_status, courier_name, total_amount
                ) VALUES (
                    :order_number, :user_id, :customer_name, :phone, :delivery_address,
                    :delivery_date, :payment_method, :card_last4, :payment_status,
                    :delivery_status, :courier_name, :total_amount
                )"
            );
            $insOrder->execute([
                ':order_number'    => $orderNumber,
                ':user_id'         => $userId,
                ':customer_name'   => $customerName,
                ':phone'           => $phone,
                ':delivery_address'=> $deliveryAddress,
                ':delivery_date'   => $selectedDate,
                ':payment_method'  => $paymentMethod,
                ':card_last4'      => $last4Clean,
                ':payment_status'  => $paymentStatus,
                ':delivery_status' => $deliveryStatus,
                ':courier_name'    => $courierName,
                ':total_amount'    => number_format($grandTotal, 2, '.', ''),
            ]);

            $orderId = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare(
                "INSERT INTO order_items (
                    order_id, flower_id, flower_title, unit_price, quantity, delivery_date
                ) VALUES (
                    :order_id, :flower_id, :flower_title, :unit_price, :quantity, :delivery_date
                )"
            );

            foreach ($cartRows as $cRow) {
                $itemDate = isset($allowedDeliveryDates[$cRow['delivery_key']]) ? $cRow['delivery_key'] : $selectedDate;
                $insItem->execute([
                    ':order_id'      => $orderId,
                    ':flower_id'     => (int)$cRow['flower_id'],
                    ':flower_title'  => (string)$cRow['name'],
                    ':unit_price'    => number_format((float)$cRow['unit_price'], 2, '.', ''),
                    ':quantity'      => (int)$cRow['qty_clean'],
                    ':delivery_date' => $itemDate,
                ]);
                $createdItems[] = [
                    'flower_title'  => (string)$cRow['name'],
                    'unit_price'    => (float)$cRow['unit_price'],
                    'quantity'      => (int)$cRow['qty_clean'],
                    'line_subtotal' => (float)$cRow['line_subtotal'],
                    'delivery_date' => $itemDate,
                ];
            }

            if ($userId !== null) {
                $clrCart = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :user_id OR session_id = :session_id");
                $clrCart->execute([
                    ':user_id'    => $userId,
                    ':session_id' => $sessionId,
                ]);
            } else {
                $clrCart = $pdo->prepare("DELETE FROM cart_items WHERE session_id = :session_id");
                $clrCart->execute([':session_id' => $sessionId]);
            }

            $pdo->commit();

            $createdOrder = [
                'order_number'    => $orderNumber,
                'customer_name'   => $customerName,
                'phone'           => $phone,
                'delivery_address'=> $deliveryAddress,
                'delivery_date'   => $selectedDate,
                'payment_method'  => $paymentMethod,
                'card_last4'      => $last4Clean,
                'payment_status'  => $paymentStatus,
                'delivery_status' => $deliveryStatus,
                'courier_name'    => $courierName,
                'total_amount'    => $grandTotal,
            ];
            $cartRows = [];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px 16px;border-radius:10px;margin-bottom:16px;'>Тапсырысты сақтау кезінде қате шықты. Қайталап көріңіз.</div>";
        }
    }
}
?>

<style>
.checkout-wrap {
    max-width: 780px;
    margin: 20px auto 48px;
    padding: 0 14px;
}
.checkout-nav-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
    gap: 12px;
    flex-wrap: wrap;
}
.checkout-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    padding: 18px;
    margin-bottom: 16px;
}
.checkout-field {
    margin-bottom: 13px;
}
.checkout-field label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 5px;
}
.checkout-field input[type="text"],
.checkout-field textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    font-size: 14px;
    background: #fff;
    box-sizing: border-box;
}
.checkout-days-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.checkout-day-btn {
    border: 1.5px solid #e5e7eb;
    background: #fff;
    border-radius: 12px;
    padding: 10px 8px;
    cursor: pointer;
    text-align: center;
    transition: all 0.15s ease;
}
.checkout-day-btn.active {
    border-color: #1565c0;
    background: #eff6ff;
}
.checkout-summary-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 7px 0;
    font-size: 14px;
    color: #374151;
}
.checkout-summary-total {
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
.btn-submit-order {
    width: 100%;
    background: #1ea852;
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 13px 16px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    margin-top: 8px;
}
</style>

<div class="checkout-wrap">
    <div class="checkout-nav-row">
        <a href="cart.php" style="color: #111827; text-decoration: none; font-weight: 700; font-size: 14px;">← Себетке қайту</a>
        <a href="catalog.php" style="color: #ad1457; text-decoration: none; font-weight: 700; font-size: 14px;">Каталог</a>
    </div>

    <div class="checkout-card" style="padding: 16px 18px;">
        <h2 style="margin: 0 0 4px; font-size: 22px; color: #111827;">Тапсырысты рәсімдеу</h2>
        <p style="margin: 0; font-size: 13px; color: #6b7280;">
            Жеткізу тек <b>Бүгін</b> және <b>Ертең</b> күндеріне — екеуі де тегін. Төлем — <b>Банк картасы</b> арқылы.
        </p>
    </div>

    <?php echo $errorHtml; ?>

    <?php if ($createdOrder !== null): ?>
        <?php
            $ordDateKey   = (string)$createdOrder['delivery_date'];
            $ordDateLabel = $allowedDeliveryDates[$ordDateKey]['label'] ?? 'Бүгін';
            $ordDateFmt   = date('d.m.Y', strtotime($ordDateKey));
        ?>
        <div class="checkout-card" style="border: 1.5px solid #bbf7d0;">
            <div style="background: #dcfce7; color: #166534; padding: 12px 14px; border-radius: 10px; font-weight: 700; margin-bottom: 14px;">
                Тапсырысыңыз сәтті рәсімделді! Нөмірі: <?php echo e($createdOrder['order_number']); ?>
            </div>

            <div class="checkout-summary-line">
                <span>Алушы:</span>
                <b><?php echo e($createdOrder['customer_name']); ?> (<?php echo e($createdOrder['phone']); ?>)</b>
            </div>
            <div class="checkout-summary-line">
                <span>Мекенжайы:</span>
                <b><?php echo e($createdOrder['delivery_address']); ?></b>
            </div>
            <div class="checkout-summary-line">
                <span>Жеткізу күні:</span>
                <b style="color: #15803d;"><?php echo e($ordDateLabel); ?> (<?php echo e($ordDateFmt); ?>) — Тегін</b>
            </div>
            <div class="checkout-summary-line">
                <span>Төлем:</span>
                <b>Банк картасы (•••• <?php echo e($createdOrder['card_last4']); ?>) — <?php echo e($createdOrder['payment_status']); ?></b>
            </div>
            <div class="checkout-summary-line">
                <span>Мәртебесі / Курьер:</span>
                <b><?php echo e($createdOrder['delivery_status']); ?> • <?php echo e($createdOrder['courier_name']); ?></b>
            </div>

            <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #f1f5f9;">
                <div style="font-size: 13px; font-weight: 700; color: #374151; margin-bottom: 6px;">Тапсырыс құрамы:</div>
                <?php foreach ($createdItems as $ci): ?>
                    <div class="checkout-summary-line">
                        <span><?php echo e($ci['flower_title']); ?> × <?php echo (int)$ci['quantity']; ?></span>
                        <b><?php echo e(formatKzt($ci['line_subtotal'])); ?></b>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="checkout-summary-total">
                <span>Төленген сома:</span>
                <span><?php echo e(formatKzt((float)$createdOrder['total_amount'])); ?></span>
            </div>

            <div style="margin-top: 16px;">
                <a href="catalog.php" style="display: inline-block; background: #1565c0; color: #fff; text-decoration: none; padding: 11px 18px; border-radius: 10px; font-weight: 700; font-size: 14px;">
                    Каталогқа оралу
                </a>
            </div>
        </div>
    <?php elseif (empty($cartRows)): ?>
        <div class="checkout-card" style="text-align: center; padding: 34px 20px;">
            <p style="margin: 0 0 14px; font-size: 15px; color: #4b5563;">Тапсырыс рәсімдеу үшін себетте кемінде бір гүл болуы керек.</p>
            <a href="catalog.php" style="display: inline-block; background: #ad1457; color: #fff; text-decoration: none; padding: 11px 20px; border-radius: 10px; font-weight: 700; font-size: 14px;">
                Гүлдер каталогына өту
            </a>
        </div>
    <?php else: ?>
        <!-- Тапсырыс құрамы -->
        <div class="checkout-card">
            <h3 style="margin: 0 0 10px; font-size: 17px; color: #111827;">Себеттегі гүлдер (<?php echo (int)$totalQty; ?> дана)</h3>
            <?php foreach ($cartRows as $row): ?>
                <?php
                    $rDateInfo = $row['delivery_info'];
                    $rDateFmt  = date('d.m.Y', strtotime($row['delivery_key']));
                ?>
                <div class="checkout-summary-line">
                    <div>
                        <b><?php echo e($row['name']); ?></b> × <?php echo (int)$row['qty_clean']; ?>
                        <div style="font-size: 12px; color: #15803d;">
                            Жеткізу: <?php echo e($rDateInfo['label']); ?> (<?php echo e($rDateFmt); ?>) — Тегін
                        </div>
                    </div>
                    <b><?php echo e(formatKzt($row['line_subtotal'])); ?></b>
                </div>
            <?php endforeach; ?>

            <div class="checkout-summary-total">
                <span>Жалпы төлем:</span>
                <span><?php echo e(formatKzt($grandTotal)); ?></span>
            </div>
        </div>

        <!-- Байланыс, жеткізу және төлем формасы -->
        <div class="checkout-card">
            <h3 style="margin: 0 0 12px; font-size: 17px; color: #111827;">Жеткізу және төлем деректері</h3>

            <form method="POST" action="checkout.php">
                <input type="hidden" name="action" value="place_order">
                <input type="hidden" id="checkout_delivery_date" name="delivery_date" value="<?php echo e($selectedDate); ?>">
                <input type="hidden" name="payment_method" value="card">

                <div class="checkout-field">
                    <label for="customer_name">Алушының аты-жөні</label>
                    <input type="text" id="customer_name" name="customer_name"
                           value="<?php echo e($customerName); ?>" placeholder="Мысалы: Кенжебек Аяла" required>
                </div>

                <div class="checkout-field">
                    <label for="phone">Телефон нөмірі</label>
                    <input type="text" id="phone" name="phone"
                           value="<?php echo e($phone); ?>" placeholder="+7 707 555 12 34" required>
                </div>

                <div class="checkout-field">
                    <label for="delivery_address">Жеткізу мекенжайы</label>
                    <textarea id="delivery_address" name="delivery_address" rows="2"
                              placeholder="Қала, көше, үй/пәтер нөмірі" required><?php echo e($deliveryAddress); ?></textarea>
                </div>

                <div class="checkout-field">
                    <label>Жеткізу күні (тек «Бүгін» немесе «Ертең» — тегін)</label>
                    <div class="checkout-days-grid">
                        <?php foreach ($allowedDeliveryDates as $dKey => $dOpt): ?>
                            <?php $isSel = ($dKey === $selectedDate); ?>
                            <button type="button"
                                    class="checkout-day-btn <?php echo $isSel ? 'active' : ''; ?>"
                                    data-date="<?php echo e($dKey); ?>"
                                    onclick="selectCheckoutDay(this)">
                                <div style="font-size: 14px; font-weight: 700; color: #111827;"><?php echo e($dOpt['label']); ?></div>
                                <div style="font-size: 12px; color: #6b7280;"><?php echo e($dOpt['sub_label']); ?></div>
                                <div style="font-size: 12px; font-weight: 700; color: #15803d; margin-top: 2px;"><?php echo e($dOpt['fee_text']); ?></div>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="checkout-field">
                    <label>Төлем тәсілі</label>
                    <div style="padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; background: #f9fafb; font-size: 14px; font-weight: 600; color: #111827;">
                        Банк картасы
                    </div>
                </div>

                <div class="checkout-field">
                    <label for="card_last4">Картаның соңғы 4 цифры</label>
                    <input type="text" id="card_last4" name="card_last4" maxlength="4"
                           value="<?php echo e($cardLast4); ?>" placeholder="4242" required>
                </div>

                <button type="submit" class="btn-submit-order">
                    Тапсырысты растау • <?php echo e(formatKzt($grandTotal)); ?>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<script>
function selectCheckoutDay(btn) {
    const val = btn.getAttribute('data-date') || '';
    const input = document.getElementById('checkout_delivery_date');
    if (input) input.value = val;

    document.querySelectorAll('.checkout-day-btn').forEach((el) => {
        el.classList.remove('active');
    });
    btn.classList.add('active');
}
</script>

<?php include 'footer.php'; ?>