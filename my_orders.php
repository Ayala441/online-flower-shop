<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'header.php';
include 'db.php';

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatKzt(float $amount): string {
    return number_format($amount, 0, '.', ' ') . ' ₸';
}

$todayDate = date('Y-m-d');
$tomDate   = date('Y-m-d', strtotime('+1 day'));

$deliveryDayLabels = [
    $todayDate => 'Бүгін',
    $tomDate   => 'Ертең',
];

$stages = [
    1 => 'Тапсырыс қабылданды',
    2 => 'Гүл шоғы дайындалуда',
    3 => 'Курьер жеткізуде',
    4 => 'Табысталды',
];

function resolveStageIndex(?string $status): int {
    $s = trim((string)$status);
    if ($s === 'Табысталды' || $s === 'Табысталды ✅') {
        return 4;
    }
    if ($s === 'Курьер жеткізуде') {
        return 3;
    }
    if ($s === 'Гүл шоғы дайындалуда') {
        return 2;
    }
    return 1;
}

$userId    = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$sessionId = session_id();

// Жаңа тапсырыстарды алу (тіркелген қолданушы немесе соңғы тапсырыстар)
if ($userId !== null) {
    $ordStmt = $pdo->prepare(
        "SELECT * FROM orders
         WHERE user_id = :user_id
         ORDER BY id DESC
         LIMIT 30"
    );
    $ordStmt->execute([':user_id' => $userId]);
} else {
    $ordStmt = $pdo->prepare(
        "SELECT * FROM orders
         WHERE user_id IS NULL
         ORDER BY id DESC
         LIMIT 15"
    );
    $ordStmt->execute();
}
$orders = $ordStmt->fetchAll(PDO::FETCH_ASSOC);

// Тапсырыс ішіндегі гүлдерді бірге топтап алу
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemStmt = $pdo->prepare(
        "SELECT order_id, flower_title, unit_price, quantity, delivery_date
         FROM order_items
         WHERE order_id IN ({$placeholders})
         ORDER BY id ASC"
    );
    $itemStmt->execute($orderIds);
    foreach ($itemStmt->fetchAll(PDO::FETCH_ASSOC) as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}
?>

<style>
.orders-wrap {
    max-width: 820px;
    margin: 20px auto 48px;
    padding: 0 14px;
}
.orders-top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
    flex-wrap: wrap;
}
.order-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    padding: 18px;
    margin-bottom: 16px;
}
.order-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 12px;
    border-bottom: 1px solid #f1f5f9;
}
.badge-paid {
    display: inline-block;
    background: #dcfce7;
    color: #166534;
    font-size: 12px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
}
.badge-delivered {
    display: inline-block;
    background: #16a34a;
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 999px;
}
.badge-active-stage {
    display: inline-block;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 999px;
}
.order-meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 10px;
    margin-top: 12px;
    font-size: 13px;
    color: #374151;
}
.order-meta-box {
    background: #f9fafb;
    border-radius: 10px;
    padding: 10px 12px;
}
.order-meta-label {
    font-size: 11px;
    color: #6b7280;
    margin-bottom: 2px;
}
.order-items-box {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #f1f5f9;
}
.order-item-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 0;
    font-size: 14px;
    color: #1f2937;
}
.tracker-box {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid #f1f5f9;
}
.tracker-steps {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 8px;
    margin-top: 8px;
}
.tracker-step {
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    border-radius: 10px;
    padding: 8px 6px;
    text-align: center;
    font-size: 12px;
    color: #6b7280;
}
.tracker-step.done {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #166534;
    font-weight: 700;
}
.tracker-step.current {
    border-color: #93c5fd;
    background: #eff6ff;
    color: #1d4ed8;
    font-weight: 700;
}
.delivered-banner {
    margin-top: 12px;
    background: #dcfce7;
    border: 1px solid #86efac;
    color: #14532d;
    padding: 10px 14px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
}
@media (max-width: 640px) {
    .tracker-steps {
        grid-template-columns: 1fr 1fr;
    }
}
</style>

<div class="orders-wrap">
    <div class="orders-top-bar">
        <a href="catalog.php" style="color: #111827; text-decoration: none; font-weight: 700; font-size: 14px;">← Каталогқа оралу</a>
        <a href="admin.php" style="color: #ad1457; text-decoration: none; font-weight: 700; font-size: 14px;">Курьер / Админ панелі →</a>
    </div>

    <div class="order-card" style="padding: 16px 18px;">
        <h2 style="margin: 0 0 4px; font-size: 22px; color: #111827;">Менің тапсырыстарым</h2>
        <p style="margin: 0; font-size: 13px; color: #6b7280;">
            Жеткізу күйін нақты уақытта қадағалаңыз. Жеткізу күндері (Бүгін / Ертең) — тегін.
        </p>
    </div>

    <?php if (empty($orders)): ?>
        <div class="order-card" style="text-align: center; padding: 34px 20px;">
            <p style="margin: 0 0 14px; font-size: 15px; color: #4b5563;">Әзірге рәсімделген тапсырыс жоқ.</p>
            <a href="catalog.php" style="display: inline-block; background: #ad1457; color: #fff; text-decoration: none; padding: 11px 20px; border-radius: 10px; font-weight: 700; font-size: 14px;">
                Гүл таңдау
            </a>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $ord): ?>
            <?php
                $ordId        = (int)$ord['id'];
                $stageIdx     = resolveStageIndex((string)($ord['delivery_status'] ?? ''));
                $isDelivered  = ($stageIdx === 4);
                $dKey         = (string)($ord['delivery_date'] ?? $todayDate);
                $dDayName     = $deliveryDayLabels[$dKey] ?? 'Бүгін';
                $dFmt         = date('d.m.Y', strtotime($dKey));
                $ordItems     = $itemsByOrder[$ordId] ?? [];
                $payStatus    = !empty($ord['payment_status']) ? (string)$ord['payment_status'] : 'Төленді';
                $last4        = (string)($ord['card_last4'] ?? '0000');
                $courierText  = !empty($ord['courier_name']) ? (string)$ord['courier_name'] : 'Арман С. (+7 707 555 12 34)';
            ?>
            <div class="order-card">
                <div class="order-head">
                    <div>
                        <div style="font-size: 17px; font-weight: 800; color: #111827;">
                            Тапсырыс №<?php echo e((string)$ord['order_number']); ?>
                        </div>
                        <div style="font-size: 12px; color: #6b7280; margin-top: 2px;">
                            Алушы: <b><?php echo e((string)$ord['customer_name']); ?></b> • <?php echo e((string)$ord['phone']); ?>
                        </div>
                    </div>

                    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <span class="badge-paid"><?php echo e($payStatus); ?> (•••• <?php echo e($last4); ?>)</span>
                        <?php if ($isDelivered): ?>
                            <span class="badge-delivered">Табысталды ✅</span>
                        <?php else: ?>
                            <span class="badge-active-stage"><?php echo e($stages[$stageIdx]); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="order-meta-grid">
                    <div class="order-meta-box">
                        <div class="order-meta-label">Жеткізу мекенжайы</div>
                        <div><b><?php echo e((string)$ord['delivery_address']); ?></b></div>
                    </div>

                    <div class="order-meta-box">
                        <div class="order-meta-label">Жеткізу күні</div>
                        <div><b style="color: #15803d;"><?php echo e($dDayName); ?> (<?php echo e($dFmt); ?>) — Тегін</b></div>
                    </div>

                    <div class="order-meta-box">
                        <div class="order-meta-label">Курьер мәліметі</div>
                        <div><b><?php echo e($courierText); ?></b></div>
                    </div>
                </div>

                <div class="order-items-box">
                    <div style="font-size: 12px; font-weight: 700; color: #6b7280; margin-bottom: 4px;">Сатып алынған гүлдер</div>
                    <?php foreach ($ordItems as $ci): ?>
                        <?php $lineSum = (float)$ci['unit_price'] * (int)$ci['quantity']; ?>
                        <div class="order-item-row">
                            <span><?php echo e((string)$ci['flower_title']); ?> × <?php echo (int)$ci['quantity']; ?></span>
                            <b><?php echo e(formatKzt($lineSum)); ?></b>
                        </div>
                    <?php endforeach; ?>

                    <div class="order-item-row" style="margin-top: 6px; padding-top: 8px; border-top: 1px dashed #e5e7eb; font-size: 15px;">
                        <b>Жалпы сома:</b>
                        <b><?php echo e(formatKzt((float)$ord['total_amount'])); ?></b>
                    </div>
                </div>

                <!-- Жеткізу трекингі -->
                <div class="tracker-box">
                    <div style="font-size: 12px; font-weight: 700; color: #374151;">Жеткізу кезеңдері</div>
                    <div class="tracker-steps">
                        <?php foreach ($stages as $stepNum => $stepLabel): ?>
                            <?php
                                $cls = 'tracker-step';
                                if ($isDelivered || $stepNum < $stageIdx) {
                                    $cls .= ' done';
                                } elseif ($stepNum === $stageIdx) {
                                    $cls .= ' current';
                                }
                            ?>
                            <div class="<?php echo e($cls); ?>">
                                <?php if ($stepNum === 4 && $isDelivered): ?>
                                    ✅ Табысталды
                                <?php elseif ($stepNum < $stageIdx || $isDelivered): ?>
                                    ✓ <?php echo e($stepLabel); ?>
                                <?php else: ?>
                                    <?php echo $stepNum; ?>. <?php echo e($stepLabel); ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($isDelivered): ?>
                        <div class="delivered-banner">
                            ✅ Тапсырыс курьер арқылы сәтті табысталды!
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>