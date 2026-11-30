<?php
include 'header.php';
include 'db.php';

// Қауіпсіз HTML экранирлеу көмекші функциясы (XSS қорғанысы)
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$reviewNotice = '';
$orderNotice  = '';

// Жүктелетін пікір суретін қауіпсіз тексеру және сақтау функциясы
function handleReviewImageUpload(array $file, string &$errorMessage): ?string {
    $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    // Сурет жүктелмесе — қалыпты жағдай (міндетті емес)
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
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

    // Файлдың нақты MIME түрін тексеру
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

    // Нақты сурет екенін қосымша тексеру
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

// 1. Жаңа пікірді қауіпсіз қабылдау және базаға жазу (Prepared Statements)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'review') {
    $flowerId   = filter_input(INPUT_POST, 'flower_id', FILTER_VALIDATE_INT);
    $authorName = trim((string)($_POST['author_name'] ?? ''));
    $ratingRaw  = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
    $comment    = trim((string)($_POST['comment'] ?? ''));

    $rating = ($ratingRaw !== false && $ratingRaw >= 1 && $ratingRaw <= 5) ? $ratingRaw : 5;
    $uploadError = '';
    $savedImagePath = null;

    if (isset($_FILES['review_image'])) {
        $savedImagePath = handleReviewImageUpload($_FILES['review_image'], $uploadError);
    }

    if (!$flowerId || $flowerId <= 0) {
        $reviewNotice = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>Гүл таңдалмаған немесе қате ID.</div>";
    } elseif ($authorName === '' || mb_strlen($authorName) > 100) {
        $reviewNotice = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>Атыңызды енгізіңіз (100 таңбаға дейін).</div>";
    } elseif ($comment === '' || mb_strlen($comment) > 1000) {
        $reviewNotice = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>Пікір мәтінін жазыңыз (1000 таңбаға дейін).</div>";
    } elseif ($uploadError !== '') {
        $reviewNotice = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>" . e($uploadError) . "</div>";
    } else {
        $checkFlower = $pdo->prepare("SELECT id FROM flowers WHERE id = :id LIMIT 1");
        $checkFlower->execute([':id' => $flowerId]);
        if ($checkFlower->fetchColumn()) {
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
            $reviewNotice = "<div style='background:#d4edda;color:#155724;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>Пікіріңіз сәтті сақталды! Рақмет. 🌸</div>";
        } else {
            $reviewNotice = "<div style='background:#f8d7da;color:#721c24;padding:12px;border-radius:8px;margin-bottom:18px;text-align:center;'>Мұндай гүл табылмады.</div>";
        }
    }
}

// 2. Тапсырысты қауіпсіз өңдеу ($_POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'order') {
    $flower = trim((string)($_POST['flower_name'] ?? ''));
    $name   = trim((string)($_POST['client_name'] ?? ''));
    $phone  = trim((string)($_POST['client_phone'] ?? ''));

    if ($flower !== '' && $name !== '' && $phone !== '') {
        $orderNotice = "<div style='background:#d4edda;color:#155724;padding:15px;border-radius:8px;margin-bottom:20px;text-align:center;'>Құрметті <b>" . e($name) . "</b>, сіздің <b>" . e($flower) . "</b> тауарына жасаған тапсырысыңыз сәтті қабылданды! Жақын арада " . e($phone) . " нөмірі арқылы хабарласамыз. 🤍</div>";
    } else {
        $orderNotice = "<div style='background:#f8d7da;color:#721c24;padding:15px;border-radius:8px;margin-bottom:20px;text-align:center;'>Барлық өрістерді толтыру міндетті!</div>";
    }
}

// 3. Іздеу, сүзу, сұрыптау және пагинация параметрлері
$search    = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$category  = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
$date_from = isset($_GET['date_from']) ? trim((string)$_GET['date_from']) : '';
$date_to   = isset($_GET['date_to']) ? trim((string)$_GET['date_to']) : '';
$sort      = isset($_GET['sort']) ? (string)$_GET['sort'] : 'newest';

if ($date_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $date_from = '';
}
if ($date_to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $date_to = '';
}

$perPage = 4;
$page    = (isset($_GET['page']) && is_numeric($_GET['page']) && (int)$_GET['page'] > 0)
           ? (int)$_GET['page']
           : 1;

$allowedSorts = [
    'newest'     => 'created_at DESC, id DESC',
    'oldest'     => 'created_at ASC, id ASC',
    'price_asc'  => 'CAST(REPLACE(REPLACE(price, " ", ""), "₸", "") AS UNSIGNED) ASC, id ASC',
    'price_desc' => 'CAST(REPLACE(REPLACE(price, " ", ""), "₸", "") AS UNSIGNED) DESC, id ASC',
    'name_asc'   => 'name ASC, id ASC',
    'name_desc'  => 'name DESC, id ASC',
];
$orderBySql = $allowedSorts[$sort] ?? $allowedSorts['newest'];

$whereClauses = [];
$params       = [];

if ($search !== '') {
    $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
    $whereClauses[] = "name LIKE :search ESCAPE '\\\\'";
    $params[':search'] = '%' . $escapedSearch . '%';
}

if ($category !== '' && $category !== 'all') {
    $whereClauses[] = "category = :category";
    $params[':category'] = $category;
}

if ($date_from !== '') {
    $whereClauses[] = "DATE(created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}

if ($date_to !== '') {
    $whereClauses[] = "DATE(created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$countSql  = "SELECT COUNT(*) FROM flowers $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalItems / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$dataSql = "SELECT * FROM flowers $whereSql ORDER BY $orderBySql LIMIT :limit OFFSET :offset";
$stmt    = $pdo->prepare($dataSql);

foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$flowers = $stmt->fetchAll();

// Көрініп тұрған гүлдердің пікірлерін бір сұраныспен алу (Prepared Statement)
$reviewsByFlower = [];
if (count($flowers) > 0) {
    $flowerIds = array_map(fn($item) => (int)$item['id'], $flowers);
    $placeholders = implode(',', array_fill(0, count($flowerIds), '?'));
    $revStmt = $pdo->prepare(
        "SELECT id, flower_id, author_name, rating, comment, review_image, created_at
         FROM reviews
         WHERE flower_id IN ($placeholders)
         ORDER BY created_at DESC, id DESC"
    );
    $revStmt->execute($flowerIds);
    foreach ($revStmt->fetchAll() as $rev) {
        $reviewsByFlower[(int)$rev['flower_id']][] = $rev;
    }
}

$categories = $pdo->query("SELECT DISTINCT category FROM flowers ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

function buildPageUrl(int $targetPage): string {
    $query = $_GET;
    $query['page'] = $targetPage;
    return '?' . http_build_query($query);
}
?>

<div class="container" style="max-width: 1200px; margin: 20px auto; padding: 0 20px;">
    <h2 style="text-align: center; color: #ad1457; margin-bottom: 25px;">🌸 Гүлдер каталогы</h2>

    <?php echo $reviewNotice; ?>
    <?php echo $orderNotice; ?>

    <!-- Іздеу, Сүзу және Сұрыптау формасы (GET) -->
    <div style="margin: 20px 0; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(233,30,99,0.05);">
        <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end;">
            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Атауы бойынша іздеу</label>
                <input type="text" name="search" placeholder="Мысалы: Раушан..."
                       value="<?php echo e($search); ?>"
                       style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Санат сүзгісі</label>
                <select name="category" style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box; background: #fff;">
                    <option value="all">Барлық санат</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo e($cat); ?>" <?php echo ($category === $cat) ? 'selected' : ''; ?>>
                            <?php echo e($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Датадан бастап</label>
                <input type="date" name="date_from"
                       value="<?php echo e($date_from); ?>"
                       style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Датаға дейін</label>
                <input type="date" name="date_to"
                       value="<?php echo e($date_to); ?>"
                       style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Сұрыптау</label>
                <select name="sort" style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box; background: #fff;">
                    <option value="newest" <?php echo ($sort === 'newest') ? 'selected' : ''; ?>>Жаңасы алдымен (Дата ↓)</option>
                    <option value="oldest" <?php echo ($sort === 'oldest') ? 'selected' : ''; ?>>Ескісі алдымен (Дата ↑)</option>
                    <option value="price_asc" <?php echo ($sort === 'price_asc') ? 'selected' : ''; ?>>Бағасы: арзаннан қымбатқа</option>
                    <option value="price_desc" <?php echo ($sort === 'price_desc') ? 'selected' : ''; ?>>Бағасы: қымбаттан арзанға</option>
                    <option value="name_asc" <?php echo ($sort === 'name_asc') ? 'selected' : ''; ?>>Атауы: А–Я</option>
                    <option value="name_desc" <?php echo ($sort === 'name_desc') ? 'selected' : ''; ?>>Атауы: Я–А</option>
                </select>
            </div>

            <div style="display: flex; gap: 8px;">
                <button type="submit" style="flex: 1; background: #ad1457; color: white; border: none; padding: 10px 14px; border-radius: 8px; cursor: pointer; font-weight: bold;">
                    Қолдану
                </button>
                <a href="catalog.php" style="background: #f1f1f1; color: #333; text-decoration: none; padding: 10px 12px; border-radius: 8px; font-size: 14px; display: inline-flex; align-items: center;">
                    Тазалау
                </a>
            </div>
        </form>

        <div style="margin-top: 12px; font-size: 13px; color: #666; text-align: right;">
            Табылды: <b><?php echo $totalItems; ?></b> гүл | Бет: <b><?php echo $page; ?> / <?php echo $totalPages; ?></b>
        </div>
    </div>

    <!-- Нәтижелер торы -->
    <div class="product-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
        <?php if (count($flowers) > 0): ?>
            <?php foreach ($flowers as $f): ?>
            <?php $flowerReviews = $reviewsByFlower[(int)$f['id']] ?? []; ?>
            <div class="product-card" style="background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.06); text-align: center; display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <img src="<?php echo e($f['image']); ?>" alt="<?php echo e($f['name']); ?>" style="width: 100%; height: 200px; object-fit: cover;">
                    <div style="padding: 15px;">
                        <span style="display: inline-block; background: #fce4ec; color: #ad1457; font-size: 12px; padding: 3px 10px; border-radius: 12px; margin-bottom: 8px;">
                            <?php echo e($f['category']); ?>
                        </span>
                        <h3 style="color: #ad1457; font-size: 16px; margin-bottom: 6px;"><?php echo e($f['name']); ?></h3>
                        <p style="font-size: 18px; font-weight: bold; color: #333; margin-bottom: 6px;"><?php echo e($f['price']); ?></p>
                        <small style="color: #888;">
                            <?php
                            $ts = strtotime((string)$f['created_at']);
                            echo $ts ? date('d.m.Y', $ts) : e(substr((string)$f['created_at'], 0, 10));
                            ?>
                        </small>
                    </div>
                </div>

                <div style="padding: 0 15px 15px 15px;">
                    <!-- Тапсырыс формасы -->
                    <form method="POST" style="margin-bottom: 14px;">
                        <input type="hidden" name="form_type" value="order">
                        <input type="hidden" name="flower_name" value="<?php echo e($f['name']); ?>">
                        <div style="margin-bottom: 8px;">
                            <input type="text" name="client_name" placeholder="Атыңыз" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box;">
                        </div>
                        <div style="margin-bottom: 10px;">
                            <input type="text" name="client_phone" placeholder="Телефон нөміріңіз" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box;">
                        </div>
                        <button type="submit" style="background: #e91e63; color: white; border: none; padding: 9px; width: 100%; border-radius: 6px; cursor: pointer; font-weight: bold;">
                            Тапсырыс беру
                        </button>
                    </form>

                    <!-- Пікірлер бөлімі -->
                    <div style="border-top: 1px solid #f0f0f0; padding-top: 10px; text-align: left;">
                        <div style="font-size: 13px; font-weight: bold; color: #ad1457; margin-bottom: 8px;">
                            💬 Пікірлер (<?php echo count($flowerReviews); ?>)
                        </div>

                        <?php foreach ($flowerReviews as $rev): ?>
                            <?php $revTs = strtotime((string)$rev['created_at']); ?>
                            <div style="background: #fff8fa; border-left: 3px solid #e91e63; padding: 6px 8px; border-radius: 4px; margin-bottom: 6px; font-size: 12px;">
                                <div style="display: flex; justify-content: space-between; font-weight: bold; color: #333;">
                                    <span><?php echo e($rev['author_name']); ?></span>
                                    <span><?php echo str_repeat('★', (int)$rev['rating']) . str_repeat('☆', 5 - (int)$rev['rating']); ?></span>
                                </div>
                                <div style="color: #444; margin-top: 3px; word-break: break-word;">
                                    <?php echo e($rev['comment']); ?>
                                </div>
                                <?php if (!empty($rev['review_image'])): ?>
                                    <div style="margin-top: 6px;">
                                        <img src="<?php echo e($rev['review_image']); ?>" alt="Сатып алушы суреті"
                                             style="width: 100%; max-height: 130px; object-fit: cover; border-radius: 6px; border: 1px solid #f2d5e0;">
                                    </div>
                                <?php endif; ?>
                                <div style="color: #999; font-size: 10px; margin-top: 4px;">
                                    <?php echo $revTs ? date('d.m.Y', $revTs) : e(substr((string)$rev['created_at'], 0, 10)); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <form method="POST" enctype="multipart/form-data" style="margin-top: 8px;">
                            <input type="hidden" name="form_type" value="review">
                            <input type="hidden" name="flower_id" value="<?php echo (int)$f['id']; ?>">
                            <input type="text" name="author_name" placeholder="Атыңыз" maxlength="100" required
                                   style="width: 100%; padding: 6px 8px; border: 1px solid #e0e0e0; border-radius: 5px; font-size: 12px; margin-bottom: 6px; box-sizing: border-box;">
                            <select name="rating" style="width: 100%; padding: 6px 8px; border: 1px solid #e0e0e0; border-radius: 5px; font-size: 12px; margin-bottom: 6px; background: #fff; box-sizing: border-box;">
                                <option value="5">★★★★★ (5 — Керемет)</option>
                                <option value="4">★★★★☆ (4 — Жақсы)</option>
                                <option value="3">★★★☆☆ (3 — Орташа)</option>
                                <option value="2">★★☆☆☆ (2 — Нашар)</option>
                                <option value="1">★☆☆☆☆ (1 — Өте нашар)</option>
                            </select>
                            <textarea name="comment" rows="2" placeholder="Пікір қалдырыңыз..." maxlength="1000" required
                                      style="width: 100%; padding: 6px 8px; border: 1px solid #e0e0e0; border-radius: 5px; font-size: 12px; margin-bottom: 6px; resize: vertical; box-sizing: border-box;"></textarea>
                            <label style="display: block; font-size: 11px; color: #666; margin-bottom: 3px;">
                                Гүл фотосы (JPG, PNG, WEBP, макс. 2 МБ):
                            </label>
                            <input type="file" name="review_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                   style="width: 100%; font-size: 11px; margin-bottom: 7px; box-sizing: border-box;">
                            <button type="submit" style="background: #6a1b9a; color: white; border: none; padding: 7px; width: 100%; border-radius: 5px; cursor: pointer; font-size: 12px; font-weight: bold;">
                                Пікір қалдыру
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align: center; color: #721c24; margin-top: 40px; font-size: 16px; grid-column: 1 / -1;">
                Таңдалған шарттар бойынша ешқандай гүл табылмады.
            </p>
        <?php endif; ?>
    </div>

    <!-- Пагинация блоктары -->
    <?php if ($totalPages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 30px; flex-wrap: wrap;">
            <?php if ($page > 1): ?>
                <a href="<?php echo e(buildPageUrl($page - 1)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid #ddd; color: #333; text-decoration: none;">
                    ← Алдыңғы
                </a>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="<?php echo e(buildPageUrl($i)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; text-decoration: none; font-weight: bold;
                          background: <?php echo ($i === $page) ? '#ad1457' : '#fff'; ?>;
                          color: <?php echo ($i === $page) ? '#fff' : '#333'; ?>;
                          border: 1px solid <?php echo ($i === $page) ? '#ad1457' : '#ddd'; ?>;">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?php echo e(buildPageUrl($page + 1)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid #ddd; color: #333; text-decoration: none;">
                    Келесі →
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>