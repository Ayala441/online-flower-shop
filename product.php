<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'header.php';
include 'db.php';

// Қауіпсіз HTML экранирлеу көмекші функциясы (XSS қорғанысы)
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Баға жолынан сандық мән шығару (мысалы: "17 500 ₸" -> 17500.0)
function parseFlowerPrice($priceValue): float {
    if (is_int($priceValue) || is_float($priceValue)) {
        return (float)$priceValue;
    }
    $cleaned = preg_replace('/[^\d.]/', '', str_replace(',', '.', (string)$priceValue));
    return $cleaned !== '' ? (float)$cleaned : 0.0;
}

function formatFlowerPrice($priceValue): string {
    if (is_string($priceValue) && mb_strpos($priceValue, '₸') !== false && trim($priceValue) !== '') {
        return trim($priceValue);
    }
    return number_format(parseFlowerPrice($priceValue), 0, '.', ' ') . ' ₸';
}

// Жүктелетін пікір суретін қауіпсіз тексеру және сақтау функциясы
function handleReviewImageUpload(array $file, string &$errorMessage): ?string {
    $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        $errorMessage = 'Сурет өлшемі сервер лимитінен асып кетті (2 МБ-тан кіші сурет таңдаңыз).';
        return null;
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        $errorMessage = 'Файлды жүктеу кезінде қате шықты (код: ' . (int)$errorCode . ').';
        return null;
    }

    $maxSize = 2 * 1024 * 1024; // 2 МБ
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxSize) {
        $errorMessage = 'Сурет өлшемі 2 МБ-тан аспауы керек.';
        return null;
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $errorMessage = 'Файл қауіпсіздік тексерісінен өтпеді.';
        return null;
    }

    $origName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExtensions, true)) {
        $errorMessage = 'Тек JPG, JPEG, PNG немесе WEBP сурет файлдарын жүктеуге болады.';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? finfo_file($finfo, $tmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mimeType) || !isset($allowedMimeToExt[$mimeType])) {
        $errorMessage = 'Жүктелген файл жарамды сурет емес.';
        return null;
    }

    if (@getimagesize($tmpName) === false) {
        $errorMessage = 'Файл зақымдалған немесе сурет емес.';
        return null;
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reviews';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errorMessage = 'Сурет сақталатын папканы құру мүмкін болмады.';
        return null;
    }

    $safeExt = $allowedMimeToExt[$mimeType];
    $newFileName = 'rev_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $safeExt;
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $newFileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        $errorMessage = 'Суретті серверге сақтау кезінде қате шықты.';
        return null;
    }

    return 'uploads/reviews/' . $newFileName;
}

// Қазақша қысқа ай атаулары (жүйе ағымдағы ай мен күнді өзі есептейді)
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

// Тек «Бүгін» және «Ертең» жеткізу күндері (екеуі де тегін)
$availableDates = [
    $todayDate => [
        'date'      => $todayDate,
        'label'     => 'Бүгін',
        'sub_label' => (int)date('j', $todayTs) . ' ' . ($kzMonthsShort[(int)date('n', $todayTs)] ?? ''),
        'fee'       => 0,
        'fee_text'  => 'Тегін',
    ],
    date('Y-m-d', $tomorrowTs) => [
        'date'      => date('Y-m-d', $tomorrowTs),
        'label'     => 'Ертең',
        'sub_label' => (int)date('j', $tomorrowTs) . ' ' . ($kzMonthsShort[(int)date('n', $tomorrowTs)] ?? ''),
        'fee'       => 0,
        'fee_text'  => 'Тегін',
    ],
];

// 1. Тауар ID-ін тексеру және алу
$flowerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$flowerId && isset($_POST['flower_id'])) {
    $flowerId = filter_var($_POST['flower_id'], FILTER_VALIDATE_INT);
}

$flower = null;
if ($flowerId && $flowerId > 0) {
    $fStmt = $pdo->prepare("SELECT * FROM flowers WHERE id = :id LIMIT 1");
    $fStmt->execute([':id' => $flowerId]);
    $flower = $fStmt->fetch(PDO::FETCH_ASSOC);
}

if (!$flower) {
    echo "<div style='max-width:680px;margin:40px auto;padding:24px;background:#fff;border-radius:14px;text-align:center;color:#721c24;'>";
    echo "<h3>Тауар табылмады</h3>";
    echo "<p><a href='catalog.php' style='color:#ad1457;font-weight:bold;'>← Каталогқа оралу</a></p>";
    echo "</div>";
    include 'footer.php';
    exit;
}

$flowerId     = (int)$flower['id'];
$userId       = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$sessionId    = session_id();
$selectedDate = $todayDate;
$selectedQty  = 1;
$noticeHtml   = '';

// 2. $_POST сұраныстарын өңдеу: пікір қалдыру, себетке салу, қазір сатып алу
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = (string)($_POST['form_type'] ?? '');

    if ($formType === 'review') {
        $authorName = trim((string)($_POST['author_name'] ?? ''));
        $ratingRaw  = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
        $comment    = trim((string)($_POST['comment'] ?? ''));

        $rating         = ($ratingRaw !== false && $ratingRaw >= 1 && $ratingRaw <= 5) ? $ratingRaw : 5;
        $uploadError    = '';
        $savedImagePath = null;

        if (isset($_FILES['review_image'])) {
            $savedImagePath = handleReviewImageUpload($_FILES['review_image'], $uploadError);
        }

        if ($authorName === '' || mb_strlen($authorName) > 100) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;text-align:center;'>Атыңызды енгізіңіз (100 таңбаға дейін).</div>";
        } elseif ($comment === '' || mb_strlen($comment) > 1000) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;text-align:center;'>Пікір мәтінін жазыңыз (1000 таңбаға дейін).</div>";
        } elseif ($uploadError !== '') {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;text-align:center;'>" . e($uploadError) . "</div>";
        } else {
            $insertReview = $pdo->prepare(
                "INSERT INTO reviews (flower_id, author_name, rating, comment, review_image)
                 VALUES (:flower_id, :author_name, :rating, :comment, :review_image)"
            );
            $insertReview->execute([
                ':flower_id'    => $flowerId,
                ':author_name'  => $authorName,
                ':rating'       => $rating,
                ':comment'      => $comment,
                ':review_image' => $savedImagePath,
            ]);
            $noticeHtml = "<div style='background:#d4edda;color:#155724;padding:12px;border-radius:10px;margin-bottom:16px;text-align:center;'>Пікіріңіз сәтті сақталды! Рақмет. 🌸</div>";
        }
    }

    if ($formType === 'add_to_cart' || $formType === 'buy_now') {
        $deliveryDate = trim((string)($_POST['delivery_date'] ?? $todayDate));
        $qtyRaw       = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $quantity     = ($qtyRaw !== false && $qtyRaw >= 1 && $qtyRaw <= 50) ? $qtyRaw : 1;
        $selectedQty  = $quantity;

        if (!isset($availableDates[$deliveryDate])) {
            $noticeHtml = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:10px;margin-bottom:16px;text-align:center;'>Жеткізу күнін «Бүгін» немесе «Ертең» етіп таңдаңыз!</div>";
        } else {
            $selectedDate = $deliveryDate;

            if ($userId !== null) {
                $findStmt = $pdo->prepare(
                    "SELECT id, quantity FROM cart_items
                     WHERE (user_id = :user_id OR session_id = :session_id)
                       AND flower_id = :flower_id
                       AND delivery_date = :delivery_date
                     LIMIT 1"
                );
                $findStmt->execute([
                    ':user_id'       => $userId,
                    ':session_id'    => $sessionId,
                    ':flower_id'     => $flowerId,
                    ':delivery_date' => $deliveryDate,
                ]);
            } else {
                $findStmt = $pdo->prepare(
                    "SELECT id, quantity FROM cart_items
                     WHERE session_id = :session_id
                       AND flower_id = :flower_id
                       AND delivery_date = :delivery_date
                     LIMIT 1"
                );
                $findStmt->execute([
                    ':session_id'    => $sessionId,
                    ':flower_id'     => $flowerId,
                    ':delivery_date' => $deliveryDate,
                ]);
            }

            $existingCartRow = $findStmt->fetch(PDO::FETCH_ASSOC);

            if ($existingCartRow) {
                $newQty = min(50, (int)$existingCartRow['quantity'] + $quantity);
                $updCart = $pdo->prepare("UPDATE cart_items SET quantity = :qty, user_id = COALESCE(user_id, :user_id) WHERE id = :id");
                $updCart->execute([
                    ':qty'     => $newQty,
                    ':user_id' => $userId,
                    ':id'      => (int)$existingCartRow['id'],
                ]);
            } else {
                $insCart = $pdo->prepare(
                    "INSERT INTO cart_items (session_id, user_id, flower_id, quantity, delivery_date)
                     VALUES (:session_id, :user_id, :flower_id, :quantity, :delivery_date)"
                );
                $insCart->execute([
                    ':session_id'    => $sessionId,
                    ':user_id'       => $userId,
                    ':flower_id'     => $flowerId,
                    ':quantity'      => $quantity,
                    ':delivery_date' => $deliveryDate,
                ]);
            }

            if ($formType === 'buy_now') {
                if (!headers_sent()) {
                    header('Location: checkout.php');
                    exit;
                }
                echo "<script>window.location.href='checkout.php';</script>";
                exit;
            } else {
                $chosenInfo = $availableDates[$deliveryDate];
                $noticeHtml = "<div style='background:#d4edda;color:#155724;padding:12px 16px;border-radius:10px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;'>"
                    . "<span>Гүл <b>" . e($chosenInfo['label']) . " (" . e(date('d.m.Y', strtotime($deliveryDate))) . ")</b> күніне тегін жеткізумен себетке салынды! 🛒</span>"
                    . "<a href='cart.php' style='background:#1565c0;color:#fff;text-decoration:none;padding:7px 14px;border-radius:8px;font-weight:bold;font-size:13px;'>Себетке өту →</a>"
                    . "</div>";
            }
        }
    }
}

// 3. Пікірлерді және орташа рейтингті алу
$revStmt = $pdo->prepare(
    "SELECT id, author_name, rating, comment, review_image, created_at
     FROM reviews
     WHERE flower_id = :flower_id
     ORDER BY created_at DESC, id DESC"
);
$revStmt->execute([':flower_id' => $flowerId]);
$reviews = $revStmt->fetchAll(PDO::FETCH_ASSOC);

$reviewCount = count($reviews);
$avgRating = 0.0;
if ($reviewCount > 0) {
    $sumRating = 0;
    foreach ($reviews as $r) {
        $sumRating += (int)$r['rating'];
    }
    $avgRating = $sumRating / $reviewCount;
}

$imgSrc         = !empty($flower['image']) ? (string)$flower['image'] : 'images/roza.jpg';
$activeDateInfo = $availableDates[$selectedDate] ?? reset($availableDates);
$reviewPhotos   = [];
foreach ($reviews as $revItem) {
    if (!empty($revItem['review_image'])) {
        $reviewPhotos[] = (string)$revItem['review_image'];
    }
}
?>

<style>
.product-column-page {
    max-width: 680px;
    margin: 18px auto 48px;
    padding: 0 14px;
}
.product-top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}
.product-block {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    padding: 18px;
    margin-bottom: 16px;
}
.product-hero-img {
    width: 100%;
    max-height: 460px;
    object-fit: cover;
    border-radius: 14px;
    display: block;
    background: #fafafa;
}
.product-price-big {
    font-size: 28px;
    font-weight: 800;
    color: #111827;
    margin: 14px 0 6px;
}
.product-title-big {
    font-size: 20px;
    font-weight: 700;
    color: #1f2937;
    margin: 0 0 14px;
    line-height: 1.35;
}
.product-days-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin: 10px 0;
}
.product-day-btn {
    border: 1.5px solid #e5e7eb;
    background: #fff;
    border-radius: 12px;
    padding: 10px 8px;
    cursor: pointer;
    text-align: center;
    transition: all 0.15s ease;
}
.product-day-btn:hover {
    border-color: #1565c0;
    background: #f8fafc;
}
.product-day-btn.active {
    border-color: #1565c0;
    background: #eff6ff;
}
.product-day-name {
    display: block;
    font-size: 14px;
    font-weight: 700;
    color: #111827;
}
.product-day-date {
    display: block;
    font-size: 12px;
    color: #6b7280;
    margin-top: 2px;
}
.product-day-fee {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #15803d;
    margin-top: 3px;
}
.product-cta-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 14px;
}
.btn-buy-now-green {
    background: #1ea852;
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 13px 14px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}
.btn-add-cart-blue {
    background: #1565c0;
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 13px 14px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}
.review-thumbs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin: 10px 0 14px;
}
.review-thumbs img {
    width: 68px;
    height: 68px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid #e5e7eb;
    display: block;
}
.review-item-card {
    border-top: 1px solid #f1f5f9;
    padding: 14px 0;
}
.review-item-card:first-child {
    border-top: none;
    padding-top: 4px;
}
</style>

<div class="product-column-page">
    <div class="product-top-bar">
        <a href="catalog.php" style="color: #111827; text-decoration: none; font-weight: 700; font-size: 14px;">
            ← Каталогқа қайту
        </a>
        <?php if (!empty($flower['category'])): ?>
            <span style="background: #fce4ec; color: #ad1457; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px;">
                <?php echo e($flower['category']); ?>
            </span>
        <?php endif; ?>
    </div>

    <?php echo $noticeHtml; ?>

    <!-- 1-блок: Үлкен сурет, баға, атау, жеткізу күні («Бүгін» / «Ертең») және 2 батырма -->
    <div class="product-block">
        <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($flower['name']); ?>" class="product-hero-img">

        <div class="product-price-big"><?php echo e(formatFlowerPrice($flower['price'])); ?></div>
        <h1 class="product-title-big"><?php echo e($flower['name']); ?></h1>

        <form method="POST" action="product.php?id=<?php echo $flowerId; ?>">
            <input type="hidden" name="flower_id" value="<?php echo $flowerId; ?>">
            <input type="hidden" id="delivery_date" name="delivery_date" value="<?php echo e($selectedDate); ?>">

            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span style="font-size: 13px; font-weight: 700; color: #1f2937;">
                    🚚 Жеткізу күнін таңдаңыз
                </span>
                <span style="font-size: 12px; color: #15803d; font-weight: 600;">
                    Бүгін және ертең жеткізу тегін
                </span>
            </div>

            <div class="product-days-row">
                <?php foreach ($availableDates as $dItem): ?>
                    <?php $isActive = ($dItem['date'] === $selectedDate); ?>
                    <button type="button"
                            class="product-day-btn <?php echo $isActive ? 'active' : ''; ?>"
                            data-date="<?php echo e($dItem['date']); ?>"
                            data-label="<?php echo e($dItem['label']); ?>"
                            data-fee-text="<?php echo e($dItem['fee_text']); ?>"
                            onclick="selectDeliveryDay(this)">
                        <span class="product-day-name"><?php echo e($dItem['label']); ?></span>
                        <span class="product-day-date"><?php echo e($dItem['sub_label']); ?></span>
                        <span class="product-day-fee"><?php echo e($dItem['fee_text']); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div id="delivery-fee-hint" style="font-size: 12px; margin-bottom: 12px; color: #15803d;">
                Таңдалған жеткізу: <b><?php echo e($activeDateInfo['label']); ?> (<?php echo e(date('d.m.Y', strtotime($selectedDate))); ?>)</b> — <b><?php echo e($activeDateInfo['fee_text']); ?></b>
            </div>

            <div style="margin-bottom: 6px; max-width: 140px;">
                <label for="quantity" style="display: block; font-size: 12px; font-weight: 700; color: #4b5563; margin-bottom: 4px;">
                    Саны (дана)
                </label>
                <input type="number" id="quantity" name="quantity" min="1" max="50"
                       value="<?php echo (int)$selectedQty; ?>" required
                       style="width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div class="product-cta-row">
                <button type="submit" name="form_type" value="buy_now" class="btn-buy-now-green">
                    Қазір сатып алу
                </button>
                <button type="submit" name="form_type" value="add_to_cart" class="btn-add-cart-blue">
                    Себетке салу
                </button>
            </div>
        </form>
    </div>

    <!-- 2-блок: Сипаттамасы -->
    <div class="product-block">
        <h2 style="font-size: 18px; margin: 0 0 10px; color: #111827;">Гүл шоғы туралы сипаттама</h2>
        <?php if (!empty($flower['description'])): ?>
            <p style="margin: 0; color: #374151; font-size: 14px; line-height: 1.6;">
                <?php echo nl2br(e((string)$flower['description'])); ?>
            </p>
        <?php else: ?>
            <p style="margin: 0; color: #374151; font-size: 14px; line-height: 1.6;">
                <b><?php echo e($flower['name']); ?></b> — жаңа үзілген, балғын гүлдерден үйлесімді етіп құрастырылған авторлық шоқ. Ұқыпты оралып, таңдаған күніңізге қарай курьер арқылы жеткізіледі.
            </p>
        <?php endif; ?>
    </div>

    <!-- 3-блок: Тауар рейтингі және сатып алушылар пікірлері -->
    <div id="reviews-section" class="product-block">
        <h2 style="font-size: 18px; margin: 0 0 12px; color: #111827;">Бағалау және пікірлер</h2>

        <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 10px;">
            <div style="font-size: 32px; font-weight: 800; color: #111827;">
                <span style="color: #f59e0b;">★</span> <?php echo $reviewCount > 0 ? number_format($avgRating, 1) : '0.0'; ?><span style="font-size: 18px; color: #6b7280; font-weight: 600;">/5</span>
            </div>
            <div style="font-size: 13px; color: #6b7280;">
                <div>Барлығы <?php echo $reviewCount; ?> пікір</div>
            </div>
        </div>

        <?php if (!empty($reviewPhotos)): ?>
            <div class="review-thumbs">
                <?php foreach (array_slice($reviewPhotos, 0, 5) as $photoPath): ?>
                    <img src="<?php echo e($photoPath); ?>" alt="Пікір суреті">
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($reviewCount > 0): ?>
            <?php foreach ($reviews as $rev): ?>
                <?php $revTs = strtotime((string)$rev['created_at']); ?>
                <div class="review-item-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                        <strong style="font-size: 14px; color: #111827;"><?php echo e($rev['author_name']); ?></strong>
                        <span style="font-size: 12px; color: #6b7280;">
                            <?php echo $revTs ? date('d.m.Y', $revTs) : e(substr((string)$rev['created_at'], 0, 10)); ?>
                        </span>
                    </div>
                    <div style="color: #f59e0b; font-size: 13px; margin: 4px 0 6px;">
                        <?php echo str_repeat('★', (int)$rev['rating']) . str_repeat('☆', 5 - (int)$rev['rating']); ?>
                    </div>
                    <p style="margin: 0; font-size: 14px; color: #374151; line-height: 1.5; word-break: break-word;">
                        <?php echo e($rev['comment']); ?>
                    </p>
                    <?php if (!empty($rev['review_image'])): ?>
                        <div style="margin-top: 8px;">
                            <img src="<?php echo e($rev['review_image']); ?>" alt="Сатып алушы суреті"
                                 style="max-width: 220px; max-height: 170px; object-fit: cover; border-radius: 10px; border: 1px solid #e5e7eb; display: block;">
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color: #6b7280; font-size: 14px; margin: 10px 0 0;">Әзірге пікір жоқ — алғашқы пікірді төменде қалдырыңыз.</p>
        <?php endif; ?>
    </div>

    <!-- 4-блок: Жаңа пікір және сурет жүктеу формасы -->
    <div class="product-block">
        <h3 style="font-size: 17px; margin: 0 0 12px; color: #111827;">Пікір қалдыру</h3>
        <form method="POST" action="product.php?id=<?php echo $flowerId; ?>#reviews-section" enctype="multipart/form-data">
            <input type="hidden" name="form_type" value="review">
            <input type="hidden" name="flower_id" value="<?php echo $flowerId; ?>">

            <div style="margin-bottom: 10px;">
                <input type="text" name="author_name" placeholder="Атыңыз" maxlength="100" required
                       style="width: 100%; padding: 9px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 10px;">
                <select name="rating" style="width: 100%; padding: 9px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; background: #fff; box-sizing: border-box;">
                    <option value="5">★★★★★ (5 — Керемет)</option>
                    <option value="4">★★★★☆ (4 — Жақсы)</option>
                    <option value="3">★★★☆☆ (3 — Орташа)</option>
                    <option value="2">★★☆☆☆ (2 — Нашар)</option>
                    <option value="1">★☆☆☆☆ (1 — Өте нашар)</option>
                </select>
            </div>

            <div style="margin-bottom: 10px;">
                <textarea name="comment" rows="3" placeholder="Гүл шоғы туралы пікіріңізді жазыңыз..." maxlength="1000" required
                          style="width: 100%; padding: 9px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; resize: vertical; box-sizing: border-box;"></textarea>
            </div>

            <div style="margin-bottom: 12px;">
                <label style="display: block; font-size: 12px; color: #4b5563; margin-bottom: 4px;">
                    Гүл фотосы (JPG, PNG, WEBP, макс. 2 МБ):
                </label>
                <input type="file" name="review_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                       style="width: 100%; font-size: 12px; box-sizing: border-box;">
            </div>

            <button type="submit" style="background: #ad1457; color: #fff; border: none; padding: 11px 16px; width: 100%; border-radius: 10px; cursor: pointer; font-size: 14px; font-weight: 700;">
                Пікірді жариялау
            </button>
        </form>
    </div>
</div>

<script>
function formatDisplayDate(ymdStr) {
    const parts = ymdStr.split('-');
    if (parts.length !== 3) return ymdStr;
    return `${parts[2]}.${parts[1]}.${parts[0]}`;
}

function selectDeliveryDay(btnEl) {
    const dateVal = btnEl.getAttribute('data-date') || '';
    const label   = btnEl.getAttribute('data-label') || '';
    const feeText = btnEl.getAttribute('data-fee-text') || 'Тегін';

    const hiddenInput = document.getElementById('delivery_date');
    if (hiddenInput) {
        hiddenInput.value = dateVal;
    }

    document.querySelectorAll('.product-day-btn').forEach((el) => {
        el.classList.remove('active');
    });
    btnEl.classList.add('active');

    const hintEl = document.getElementById('delivery-fee-hint');
    if (hintEl) {
        hintEl.innerHTML = `Таңдалған жеткізу: <b>${label} (${formatDisplayDate(dateVal)})</b> — <b>${feeText}</b>`;
    }
}
</script>

<?php include 'footer.php'; ?>