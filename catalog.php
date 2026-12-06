<?php
include 'header.php';
include 'db.php';

// Қауіпсіз HTML экранирлеу көмекші функциясы (XSS қорғанысы)
function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 1. Іздеу, сүзу, сұрыптау және пагинация параметрлері ($_GET + серверлік тексеру)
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
    'newest'      => 'f.created_at DESC, f.id DESC',
    'oldest'      => 'f.created_at ASC, f.id ASC',
    'rating_desc' => 'avg_rating DESC, review_count DESC, f.id DESC',
    'price_asc'   => 'CAST(REPLACE(REPLACE(f.price, " ", ""), "₸", "") AS UNSIGNED) ASC, f.id ASC',
    'price_desc'  => 'CAST(REPLACE(REPLACE(f.price, " ", ""), "₸", "") AS UNSIGNED) DESC, f.id ASC',
    'name_asc'    => 'f.name ASC, f.id ASC',
    'name_desc'   => 'f.name DESC, f.id ASC',
];
$orderBySql = $allowedSorts[$sort] ?? $allowedSorts['newest'];

$whereClauses = [];
$params       = [];

if ($search !== '') {
    $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
    $whereClauses[] = "f.name LIKE :search ESCAPE '\\\\'";
    $params[':search'] = '%' . $escapedSearch . '%';
}

if ($category !== '' && $category !== 'all') {
    $whereClauses[] = "f.category = :category";
    $params[':category'] = $category;
}

if ($date_from !== '') {
    $whereClauses[] = "DATE(f.created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}

if ($date_to !== '') {
    $whereClauses[] = "DATE(f.created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$countSql  = "SELECT COUNT(*) FROM flowers f $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalItems / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Орташа рейтинг пен пікір санын бір сұраныспен есептеу (Prepared Statement)
$dataSql = "
    SELECT
        f.*,
        COALESCE(AVG(r.rating), 0) AS avg_rating,
        COUNT(r.id) AS review_count
    FROM flowers f
    LEFT JOIN reviews r ON r.flower_id = f.id
    $whereSql
    GROUP BY f.id
    ORDER BY $orderBySql
    LIMIT :limit OFFSET :offset
";
$stmt = $pdo->prepare($dataSql);

foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$flowers = $stmt->fetchAll();

$categories = $pdo->query("SELECT DISTINCT category FROM flowers ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

function buildPageUrl(int $targetPage): string {
    $query = $_GET;
    $query['page'] = $targetPage;
    return '?' . http_build_query($query);
}
?>

<div class="container" style="max-width: 1200px; margin: 20px auto; padding: 0 20px;">
    <h2 style="text-align: center; color: #ad1457; margin-bottom: 25px;">🌸 Гүлдер жеткізу каталогы</h2>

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
                    <option value="rating_desc" <?php echo ($sort === 'rating_desc') ? 'selected' : ''; ?>>Рейтингі жоғары</option>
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

    <!-- Нәтижелер торы (жинақы карточкалар) -->
    <div class="product-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
        <?php if (count($flowers) > 0): ?>
            <?php foreach ($flowers as $f): ?>
                <?php
                    $avgRating   = number_format((float)($f['avg_rating'] ?? 0), 1);
                    $reviewCount = (int)($f['review_count'] ?? 0);
                    $ts          = strtotime((string)$f['created_at']);
                    $dateText    = $ts ? date('d.m.Y', $ts) : e(substr((string)$f['created_at'], 0, 10));
                ?>
                <div class="product-card" style="background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.06); text-align: center; display: flex; flex-direction: column; justify-content: space-between;">
                    <a href="product.php?id=<?php echo (int)$f['id']; ?>" style="text-decoration: none; color: inherit; display: block;">
                        <img src="<?php echo e($f['image']); ?>" alt="<?php echo e($f['name']); ?>" style="width: 100%; height: 200px; object-fit: cover; display: block;">
                        <div style="padding: 15px;">
                            <span style="display: inline-block; background: #fce4ec; color: #ad1457; font-size: 12px; padding: 3px 10px; border-radius: 12px; margin-bottom: 8px;">
                                <?php echo e($f['category']); ?>
                            </span>
                            <h3 style="color: #ad1457; font-size: 16px; margin-bottom: 6px;"><?php echo e($f['name']); ?></h3>
                            <div style="font-size: 13px; color: #555; margin-bottom: 6px;">
                                <span style="color: #f59e0b; font-weight: bold;">★ <?php echo $reviewCount > 0 ? $avgRating : 'Жаңа'; ?></span>
                                <span>(<?php echo $reviewCount; ?> пікір)</span>
                            </div>
                            <p style="font-size: 18px; font-weight: bold; color: #333; margin-bottom: 6px;"><?php echo e($f['price']); ?></p>
                            <small style="color: #888;"><?php echo $dateText; ?></small>
                        </div>
                    </a>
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