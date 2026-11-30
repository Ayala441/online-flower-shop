<?php
include 'header.php';
include 'db.php';

// 1. Кіріс параметрлерін қабылдау
$search    = isset($_GET['search']) ? trim($_GET['search']) : '';
$category  = isset($_GET['category']) ? trim($_GET['category']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to   = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$sort      = isset($_GET['sort']) ? $_GET['sort'] : 'newest';

// Дата пішімін тексеру (YYYY-MM-DD)
if ($date_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
    $date_from = '';
}
if ($date_to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
    $date_to = '';
}

// Пагинация параметрлері
$perPage = 4; // Бір бетте көрсетілетін гүл саны
$page    = (isset($_GET['page']) && is_numeric($_GET['page']) && (int)$_GET['page'] > 0)
           ? (int)$_GET['page']
           : 1;

// 2. Сұрыптауға рұқсат етілген бағандар (whitelist)
$allowedSorts = [
    'newest'     => 'created_at DESC, id DESC',
    'oldest'     => 'created_at ASC, id ASC',
    'price_asc'  => 'CAST(REPLACE(REPLACE(price, " ", ""), "₸", "") AS UNSIGNED) ASC, id ASC',
    'price_desc' => 'CAST(REPLACE(REPLACE(price, " ", ""), "₸", "") AS UNSIGNED) DESC, id ASC',
    'name_asc'   => 'name ASC, id ASC',
    'name_desc'  => 'name DESC, id ASC',
];
$orderBySql = $allowedSorts[$sort] ?? $allowedSorts['newest'];

// 3. Динамикалық WHERE сүзгілерін жинау (Prepared Statements)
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

// 4. Жалпы сәйкес жазба санын есептеу
$countSql  = "SELECT COUNT(*) FROM flowers $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalItems / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// 5. Негізгі сұраныс: Іздеу + Сүзу + Сұрыптау + Пагинация
$dataSql = "SELECT * FROM flowers $whereSql ORDER BY $orderBySql LIMIT :limit OFFSET :offset";
$stmt    = $pdo->prepare($dataSql);

foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$flowers = $stmt->fetchAll();

// Санаттар тізімін базадан алу
$categories = $pdo->query("SELECT DISTINCT category FROM flowers ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

// Пагинация сілтемесінде барлық сүзгі мен сұрыптауды сақтау
function buildPageUrl(int $targetPage): string {
    $query = $_GET;
    $query['page'] = $targetPage;
    return '?' . http_build_query($query);
}
?>

<div class="container" style="max-width: 1200px; margin: 20px auto; padding: 0 20px;">
    <h2 style="text-align: center; color: #ad1457; margin-bottom: 25px;">🌸 Гүлдер каталогы</h2>

    <!-- Іздеу, Сүзу және Сұрыптау формасы (GET) -->
    <div style="margin: 20px 0; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(233,30,99,0.05);">
        <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end;">
            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Атауы бойынша іздеу</label>
                <input type="text" name="search" placeholder="Мысалы: Раушан..."
                       value="<?php echo htmlspecialchars($search); ?>"
                       style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Санат сүзгісі</label>
                <select name="category" style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box; background: #fff;">
                    <option value="all">Барлық санат</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($category === $cat) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Датадан бастап</label>
                <input type="date" name="date_from"
                       value="<?php echo htmlspecialchars($date_from); ?>"
                       style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
            </div>

            <div>
                <label style="display: block; font-size: 13px; color: #444; margin-bottom: 5px;">Датаға дейін</label>
                <input type="date" name="date_to"
                       value="<?php echo htmlspecialchars($date_to); ?>"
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

    <?php
    // Тапсырысты серверде өңдеу ($_POST)
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $flower = htmlspecialchars($_POST['flower_name'] ?? '');
        $name   = htmlspecialchars($_POST['client_name'] ?? '');
        $phone  = htmlspecialchars($_POST['client_phone'] ?? '');

        if (!empty($flower) && !empty($name) && !empty($phone)) {
            echo "<div style='background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center;'>Құрметті <b>$name</b>, сіздің <b>$flower</b> тауарына жасаған тапсырысыңыз сәтті қабылданды! Жақын арада $phone нөмірі арқылы хабарласамыз. 🤍</div>";
        } else {
            echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center;'>Барлық өрістерді толтыру міндетті!</div>";
        }
    }
    ?>

    <!-- Нәтижелер торы -->
    <div class="product-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
        <?php if (count($flowers) > 0): ?>
            <?php foreach ($flowers as $f): ?>
            <div class="product-card" style="background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.06); text-align: center; display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <img src="<?php echo htmlspecialchars($f['image']); ?>" alt="<?php echo htmlspecialchars($f['name']); ?>" style="width: 100%; height: 200px; object-fit: cover;">
                    <div style="padding: 15px;">
                        <span style="display: inline-block; background: #fce4ec; color: #ad1457; font-size: 12px; padding: 3px 10px; border-radius: 12px; margin-bottom: 8px;">
                            <?php echo htmlspecialchars($f['category']); ?>
                        </span>
                        <h3 style="color: #ad1457; font-size: 16px; margin-bottom: 6px;"><?php echo htmlspecialchars($f['name']); ?></h3>
                        <p style="font-size: 18px; font-weight: bold; color: #333; margin-bottom: 6px;"><?php echo htmlspecialchars($f['price']); ?></p>
                        <small style="color: #888;">
                            <?php
                            $ts = strtotime($f['created_at']);
                            echo $ts ? date('d.m.Y', $ts) : htmlspecialchars(substr($f['created_at'], 0, 10));
                            ?>
                        </small>
                    </div>
                </div>

                <div style="padding: 0 15px 15px 15px;">
                    <form method="POST">
                        <input type="hidden" name="flower_name" value="<?php echo htmlspecialchars($f['name']); ?>">
                        <div style="margin-bottom: 8px;">
                            <input type="text" name="client_name" placeholder="Атыңыз" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box;">
                        </div>
                        <div style="margin-bottom: 12px;">
                            <input type="text" name="client_phone" placeholder="Телефон нөміріңіз" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box;">
                        </div>
                        <button type="submit" style="background: #e91e63; color: white; border: none; padding: 10px; width: 100%; border-radius: 6px; cursor: pointer; font-weight: bold;">
                            Тапсырыс беру
                        </button>
                    </form>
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
                <a href="<?php echo htmlspecialchars(buildPageUrl($page - 1)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid #ddd; color: #333; text-decoration: none;">
                    ← Алдыңғы
                </a>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="<?php echo htmlspecialchars(buildPageUrl($i)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; text-decoration: none; font-weight: bold;
                          background: <?php echo ($i === $page) ? '#ad1457' : '#fff'; ?>;
                          color: <?php echo ($i === $page) ? '#fff' : '#333'; ?>;
                          border: 1px solid <?php echo ($i === $page) ? '#ad1457' : '#ddd'; ?>;">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?php echo htmlspecialchars(buildPageUrl($page + 1)); ?>"
                   style="padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid #ddd; color: #333; text-decoration: none;">
                    Келесі →
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>