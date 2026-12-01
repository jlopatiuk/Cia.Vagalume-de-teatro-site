<?php
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

$storageDirectory = __DIR__ . DIRECTORY_SEPARATOR . '.vagalumes';
$uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
$dataFile = $storageDirectory . DIRECTORY_SEPARATOR . 'content.php';
$storagePrefix = "<?php http_response_code(404); exit; ?>\n";
$defaultImage = 'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.37_6df1b1f4.jpg';
$homeHeroImage = 'img/img2/home-hero.jpg';
$homeHeroMobileImage = 'img/img2/home-hero-mobile.jpg';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function verifyAdminPassword(string $password, string $storedHash): bool
{
    if (password_verify($password, $storedHash)) {
        return true;
    }

    $parts = explode('$', $storedHash);
    if (count($parts) !== 4 || $parts[0] !== 'pbkdf2_sha256' || !ctype_digit($parts[1])) {
        return false;
    }

    $iterations = (int) $parts[1];
    if ($iterations < 100000 || $iterations > 2000000) {
        return false;
    }

    $calculatedHash = hash_pbkdf2('sha256', $password, $parts[2], $iterations);
    return hash_equals($parts[3], $calculatedHash);
}

function defaultStore(string $image): array
{
    $images = [
        $image,
        'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.44_562ce0ac.jpg',
        'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.49_4a91fa51.jpg',
        'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.56_4ab1b440.jpg',
    ];

    $events = [];
    $news = [];
    $gallery = [];
    $titles = [
        'Vagalumes brilham em nova apresentação',
        'Energia e música no palco',
        'Uma noite para guardar na memória',
        'Nós brilhamos em cena',
    ];
    $descriptions = [
        'Confira os melhores momentos de mais uma noite especial do grupo.',
        'O público cantou junto e fez parte de uma apresentação inesquecível.',
        'Veja os registros e as histórias que marcaram esse encontro.',
        'O Vagalumes segue levando alegria, presença e emoção para o público.',
    ];

    foreach ($images as $index => $imagePath) {
        $events[] = [
            'id' => 'evento-inicial-' . $index,
            'title' => $index === 0 ? 'Próximo evento' : 'Apresentação Vagalumes',
            'date' => 'Em breve',
            'location' => 'A confirmar',
            'description' => '',
            'image' => $imagePath,
        ];
        $news[] = [
            'id' => 'noticia-inicial-' . $index,
            'title' => $titles[$index],
            'date' => '13 de janeiro de 2025',
            'description' => $descriptions[$index],
            'image' => $imagePath,
        ];
        $gallery[] = [
            'id' => 'foto-inicial-' . $index,
            'caption' => $titles[$index],
            'image' => $imagePath,
        ];
    }

    return [
        'password_hash' => null,
        'events' => $events,
        'news' => $news,
        'presentations' => [[
            'id' => 'espetaculo-vielas',
            'title' => 'Vielas',
            'date' => '',
            'location' => '',
            'description' => '',
            'image' => $image,
        ]],
        'gallery' => $gallery,
        'messages' => [],
    ];
}

function saveStore(string $file, string $prefix, array $store): void
{
    $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Não foi possível preparar os dados para salvar.');
    }

    $temporaryFile = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
    $written = file_put_contents($temporaryFile, $prefix . $json, LOCK_EX);
    if ($written === false || $written !== strlen($prefix . $json)) {
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
        throw new RuntimeException('Não foi possível salvar os dados. Verifique a permissão de escrita da pasta .vagalumes.');
    }

    if (!rename($temporaryFile, $file)) {
        unlink($temporaryFile);
        throw new RuntimeException('Não foi possível atualizar o arquivo de dados.');
    }
}

function formText(string $key, string $label, int $maxLength, bool $required = true): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($required && $value === '') {
        throw new RuntimeException('Preencha o campo "' . $label . '".');
    }
    if (strlen($value) > $maxLength) {
        throw new RuntimeException('O campo "' . $label . '" excede o limite de ' . $maxLength . ' caracteres.');
    }
    return $value;
}

function formDate(string $key, string $label): string
{
    $value = formText($key, $label, 10);
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new RuntimeException('Informe uma data válida para "' . $label . '".');
    }
    return $value;
}

function optionalHttpUrl(string $key, string $label): string
{
    $value = formText($key, $label, 2048, false);
    if ($value === '') {
        return '';
    }

    $scheme = parse_url($value, PHP_URL_SCHEME);
    if (filter_var($value, FILTER_VALIDATE_URL) === false
        || !is_string($scheme)
        || !in_array(strtolower($scheme), ['http', 'https'], true)) {
        throw new RuntimeException('Informe um link HTTP ou HTTPS válido para "' . $label . '".');
    }
    return $value;
}

function saveUploadedImage(string $uploadDirectory): string
{
    if (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('O envio da imagem falhou. Tente novamente com um arquivo de até 8 MB.');
    }
    if ($_FILES['image']['size'] > 8 * 1024 * 1024 || !is_uploaded_file($_FILES['image']['tmp_name'])) {
        throw new RuntimeException('A imagem deve ter no máximo 8 MB.');
    }

    $imageInfo = getimagesize($_FILES['image']['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    $mime = $imageInfo['mime'] ?? '';
    if ($imageInfo === false || !isset($extensions[$mime])) {
        throw new RuntimeException('Envie uma imagem JPG, PNG, GIF ou WebP válida.');
    }
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Não foi possível criar a pasta uploads.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($_FILES['image']['tmp_name'], $destination)) {
        throw new RuntimeException('Não foi possível guardar a imagem enviada.');
    }
    return 'uploads/' . $filename;
}

function displayDate(string $date): string
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed ? $parsed->format('d/m/Y') : $date;
}

if (!is_dir($storageDirectory) && !mkdir($storageDirectory, 0755, true) && !is_dir($storageDirectory)) {
    http_response_code(500);
    exit('Não foi possível criar a pasta .vagalumes. Verifique as permissões do servidor.');
}

if (!is_file($dataFile)) {
    saveStore($dataFile, $storagePrefix, defaultStore($defaultImage));
}

$storedContent = file_get_contents($dataFile);
if ($storedContent === false || strpos($storedContent, $storagePrefix) !== 0) {
    http_response_code(500);
    exit('O arquivo de dados está inválido. Verifique a pasta .vagalumes.');
}

$store = json_decode(substr($storedContent, strlen($storagePrefix)), true);
if (!is_array($store) || !isset($store['events'], $store['news'], $store['presentations'], $store['gallery'])) {
    http_response_code(500);
    exit('Não foi possível ler os dados do site. Verifique o arquivo .vagalumes/content.php.');
}
if (!isset($store['messages']) || !is_array($store['messages'])) {
    $store['messages'] = [];
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isAdminPage = isset($_GET['admin']);
$message = (string) ($_SESSION['flash_message'] ?? '');
unset($_SESSION['flash_message']);
$configuredAdminSetupKey = getenv('VAGALUMES_ADMIN_SETUP_KEY');
$adminSetupKey = is_string($configuredAdminSetupKey) ? $configuredAdminSetupKey : '';
$canSetupAdmin = strlen($adminSetupKey) >= 32;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadedImage = '';
    $action = '';
    try {
        if (!hash_equals((string) $_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Sua sessão expirou. Atualize a página e tente novamente.');
        }

        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'setup') {
            if ($store['password_hash'] !== null) {
                throw new RuntimeException('A senha do painel já foi configurada. Entre com sua senha.');
            }
            if (!$canSetupAdmin) {
                throw new RuntimeException('A configuração inicial está desativada. Defina VAGALUMES_ADMIN_SETUP_KEY no ambiente do servidor com pelo menos 32 caracteres.');
            }
            if (!hash_equals($adminSetupKey, (string) ($_POST['setup_key'] ?? ''))) {
                throw new RuntimeException('Chave de configuração inválida.');
            }
            $password = (string) ($_POST['password'] ?? '');
            $confirmation = (string) ($_POST['password_confirmation'] ?? '');
            if (strlen($password) < 10) {
                throw new RuntimeException('A senha precisa ter pelo menos 10 caracteres.');
            }
            if (!hash_equals($password, $confirmation)) {
                throw new RuntimeException('A confirmação da senha não confere.');
            }
            $store['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            saveStore($dataFile, $storagePrefix, $store);
            session_regenerate_id(true);
            $_SESSION['authenticated'] = true;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['flash_message'] = 'Senha criada. O painel está pronto para uso.';
            header('Location: index.php?admin=1');
            exit;
        }

        if ($action === 'login') {
            $password = (string) ($_POST['password'] ?? '');
            if (!is_string($store['password_hash']) || !verifyAdminPassword($password, $store['password_hash'])) {
                throw new RuntimeException('Senha incorreta.');
            }
            session_regenerate_id(true);
            $_SESSION['authenticated'] = true;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: index.php?admin=1');
            exit;
        }

        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: index.php');
            exit;
        }

        if ($action === 'send_contact_message') {
            $name = formText('name', 'nome', 120);
            $email = formText('email', 'e-mail', 254);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Informe um endereço de e-mail válido.');
            }
            $subject = formText('subject', 'assunto', 160);
            $body = formText('message', 'mensagem', 5000);
            $store['messages'][] = [
                'id' => bin2hex(random_bytes(12)),
                'name' => $name,
                'email' => $email,
                'subject' => $subject,
                'message' => $body,
                'received_at' => date(DATE_ATOM),
            ];
            saveStore($dataFile, $storagePrefix, $store);
            $_SESSION['flash_message'] = 'Sua mensagem foi enviada. Obrigado por entrar em contato!';
            header('Location: index.php?pagina=contato');
            exit;
        }

        if (empty($_SESSION['authenticated'])) {
            throw new RuntimeException('Entre no painel antes de fazer alterações.');
        }

        if ($action === 'delete_message') {
            $messageId = (string) ($_POST['id'] ?? '');
            $oldCount = count($store['messages']);
            $store['messages'] = array_values(array_filter(
                $store['messages'],
                static function ($item) use ($messageId): bool {
                    return !isset($item['id']) || $item['id'] !== $messageId;
                }
            ));
            if (count($store['messages']) === $oldCount) {
                throw new RuntimeException('A mensagem não foi encontrada.');
            }
            saveStore($dataFile, $storagePrefix, $store);
            $_SESSION['flash_message'] = 'Mensagem removida.';
            header('Location: index.php?admin=1#mensagens');
            exit;
        }

        $section = (string) ($_POST['section'] ?? '');
        $collections = [
            'event' => 'events',
            'news' => 'news',
            'presentation' => 'presentations',
            'gallery' => 'gallery',
        ];
        if (!isset($collections[$section])) {
            throw new RuntimeException('A seção solicitada não é válida.');
        }
        $collection = $collections[$section];

        if ($action === 'delete') {
            $id = (string) ($_POST['id'] ?? '');
            $before = count($store[$collection]);
            $store[$collection] = array_values(array_filter(
                $store[$collection],
                static function ($item) use ($id): bool {
                    return !isset($item['id']) || $item['id'] !== $id;
                }
            ));
            if (count($store[$collection]) === $before) {
                throw new RuntimeException('O item não foi encontrado.');
            }
            saveStore($dataFile, $storagePrefix, $store);
            $_SESSION['flash_message'] = 'Item removido.';
        } elseif ($action === 'add' || $action === 'update') {
            $uploadedImage = saveUploadedImage($uploadDirectory);
            $itemIndex = null;
            $existingItem = [];
            if ($action === 'update') {
                $id = (string) ($_POST['id'] ?? '');
                foreach ($store[$collection] as $index => $currentItem) {
                    if (isset($currentItem['id']) && $currentItem['id'] === $id) {
                        $itemIndex = $index;
                        $existingItem = $currentItem;
                        break;
                    }
                }
                if ($itemIndex === null) {
                    throw new RuntimeException('O item que você tentou editar não foi encontrado.');
                }
            }

            if ($section === 'gallery') {
                $item = [
                    'id' => $action === 'update' ? $existingItem['id'] : bin2hex(random_bytes(8)),
                    'caption' => formText('title', 'descrição', 120, false),
                    'image' => $uploadedImage !== '' ? $uploadedImage : (string) ($existingItem['image'] ?? ''),
                ];
                if ($action === 'add' && $item['image'] === '') {
                    throw new RuntimeException('Escolha uma imagem para adicionar à galeria.');
                }
            } elseif ($section === 'event') {
                $item = [
                    'id' => $action === 'update' ? $existingItem['id'] : bin2hex(random_bytes(8)),
                    'title' => formText('title', 'título', 120),
                    'date' => $action === 'add' ? formDate('date', 'data') : formText('date', 'data', 30),
                    'location' => formText('location', 'local', 120),
                    'ticket_url' => optionalHttpUrl('ticket_url', 'link de participação'),
                    'price' => formText('price', 'preço', 80, false),
                    'classification' => formText('classification', 'classificação indicativa', 60, false),
                    'actors' => formText('actors', 'atores', 500, false),
                    'description' => formText('description', 'descrição', 1000, false),
                    'image' => $uploadedImage !== '' ? $uploadedImage : (string) ($existingItem['image'] ?? $defaultImage),
                ];
            } elseif ($section === 'presentation') {
                $item = [
                    'id' => $action === 'update' ? $existingItem['id'] : bin2hex(random_bytes(8)),
                    'title' => formText('title', 'título', 120),
                    'date' => formText('date', 'data', 30, false),
                    'location' => formText('location', 'local', 120, false),
                    'description' => formText('description', 'descrição', 1000, false),
                    'image' => $uploadedImage !== '' ? $uploadedImage : (string) ($existingItem['image'] ?? $defaultImage),
                ];
            } else {
                $item = [
                    'id' => $action === 'update' ? $existingItem['id'] : bin2hex(random_bytes(8)),
                    'title' => formText('title', 'título', 120),
                    'date' => $action === 'add' ? formDate('date', 'data') : formText('date', 'data', 30),
                    'description' => formText('description', 'texto', 2000),
                    'image' => $uploadedImage !== '' ? $uploadedImage : (string) ($existingItem['image'] ?? $defaultImage),
                ];
            }
            if ($action === 'update') {
                $store[$collection][$itemIndex] = $item;
            } else {
                $store[$collection][] = $item;
            }
            try {
                saveStore($dataFile, $storagePrefix, $store);
            } catch (RuntimeException $exception) {
                if ($uploadedImage !== '') {
                    $savedPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $uploadedImage);
                    if (is_file($savedPath)) {
                        unlink($savedPath);
                    }
                }
                throw $exception;
            }
            $_SESSION['flash_message'] = $action === 'update' ? 'Item atualizado.' : 'Novo item adicionado.';
        } else {
            throw new RuntimeException('A ação solicitada não é válida.');
        }

        header('Location: index.php?admin=1');
        exit;
    } catch (RuntimeException $exception) {
        if ($uploadedImage !== '') {
            $savedPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $uploadedImage);
            if (is_file($savedPath)) {
                unlink($savedPath);
            }
        }
        $message = $exception->getMessage();
        $isAdminPage = $action !== 'send_contact_message';
    }
}

$isAuthenticated = !empty($_SESSION['authenticated']);
$page = (string) ($_GET['pagina'] ?? 'home');
$pages = ['home', 'agenda', 'evento', 'apresentacoes', 'espetaculo', 'noticias', 'galeria', 'historia', 'participacoes', 'contato', 'noticia', 'skoliosys'];
if (!in_array($page, $pages, true)) {
    http_response_code(404);
    $page = 'home';
}
$pageTitles = [
    'home' => 'Cia. Vagalume de Teatro | Campo Verde, MT',
    'agenda' => 'Agenda | Vagalumes',
    'evento' => 'Evento | Vagalumes',
    'apresentacoes' => 'Espetáculos | Vagalumes',
    'espetaculo' => 'Espetáculo | Vagalumes',
    'noticias' => 'Notícias | Vagalumes',
    'galeria' => 'Galeria | Vagalumes',
    'historia' => 'História | Vagalumes',
    'participacoes' => 'Participações | Vagalumes',
    'contato' => 'Contato | Vagalumes',
    'noticia' => 'Notícia | Vagalumes',
    'skoliosys' => 'SKOLIOSYS | Banda de Rock',
];
$requestHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
if (!preg_match('/\A[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z/', $requestHost)) {
    $requestHost = 'localhost';
}
$requestScheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
$baseUrl = $requestScheme . '://' . $requestHost . ($scriptDirectory === '/' || $scriptDirectory === '.' ? '' : $scriptDirectory);
$selectedNews = null;
$selectedEvent = null;
$selectedPresentation = null;
if ($page === 'noticia') {
    foreach ($store['news'] as $newsItem) {
        if (isset($newsItem['id']) && (string) $newsItem['id'] === (string) ($_GET['id'] ?? '')) {
            $selectedNews = $newsItem;
            break;
        }
    }
    if ($selectedNews === null && count($store['news']) > 0) {
        $selectedNews = $store['news'][0];
    }
}
$agendaEvents = array_reverse($store['events']);
$upcomingEvents = [];
$pastEvents = [];
$today = new DateTimeImmutable('today');
foreach ($agendaEvents as $event) {
    $eventDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($event['date'] ?? ''));
    if ($eventDate === false || $eventDate >= $today) {
        $upcomingEvents[] = $event;
    } else {
        $pastEvents[] = $event;
    }
}
usort($upcomingEvents, static function (array $first, array $second): int {
    return strcmp((string) ($first['date'] ?? ''), (string) ($second['date'] ?? ''));
});
usort($pastEvents, static function (array $first, array $second): int {
    return strcmp((string) ($second['date'] ?? ''), (string) ($first['date'] ?? ''));
});
$eventsPerPage = 9;
$agendaPageCount = max(1, (int) ceil(count($pastEvents) / $eventsPerPage));
$agendaPage = min(max(1, (int) ($_GET['pagina_agenda'] ?? 1)), $agendaPageCount);
$paginatedPastEvents = array_slice($pastEvents, ($agendaPage - 1) * $eventsPerPage, $eventsPerPage);
if ($page === 'evento') {
    foreach ($store['events'] as $event) {
        if (isset($event['id']) && (string) $event['id'] === (string) ($_GET['id'] ?? '')) {
            $selectedEvent = $event;
            break;
        }
    }
    if ($selectedEvent === null) {
        http_response_code(404);
    }
}
if ($page === 'espetaculo') {
    foreach ($store['presentations'] as $presentation) {
        if (isset($presentation['id']) && (string) $presentation['id'] === (string) ($_GET['id'] ?? '')) {
            $selectedPresentation = $presentation;
            break;
        }
    }
    if ($selectedPresentation === null) {
        http_response_code(404);
    }
}
$shareUrl = $baseUrl . '/index.php?' . http_build_query(
    in_array($page, ['noticia', 'evento', 'espetaculo'], true) && isset($_GET['id'])
        ? ['pagina' => $page, 'id' => (string) $_GET['id']]
        : ['pagina' => $page]
);
$shareTitle = $page === 'noticia' && $selectedNews !== null
    ? (string) $selectedNews['title']
    : ($page === 'evento' && $selectedEvent !== null
        ? (string) $selectedEvent['title']
        : ($page === 'espetaculo' && $selectedPresentation !== null
            ? (string) $selectedPresentation['title']
            : $pageTitles[$page]));
$shareDescription = $page === 'noticia' && $selectedNews !== null
    ? (string) $selectedNews['description']
    : ($page === 'evento' && $selectedEvent !== null
        ? (string) ($selectedEvent['description'] ?: $selectedEvent['location'])
        : ($page === 'espetaculo' && $selectedPresentation !== null
            ? (string) (($selectedPresentation['description'] ?? '') ?: 'Espetáculo do grupo Vagalumes de Teatro.')
            : 'Vagalumes de Teatro — apresentações, agenda, notícias e galeria.'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($shareTitle); ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo h($baseUrl . '/img/favicon-32.png?v=1'); ?>">
    <meta name="description" content="<?php echo h($shareDescription); ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Cia. Vagalume de Teatro">
    <meta property="og:title" content="<?php echo h($shareTitle); ?>">
    <meta property="og:description" content="<?php echo h($shareDescription); ?>">
    <meta property="og:image" content="<?php echo h($baseUrl . '/img/whatsapp-preview.jpg'); ?>">
    <meta property="og:image:secure_url" content="<?php echo h($baseUrl . '/img/whatsapp-preview.jpg'); ?>">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Logo do grupo Vagalumes de Teatro">
    <meta property="og:url" content="<?php echo h($shareUrl); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo h($shareTitle); ?>">
    <meta name="twitter:description" content="<?php echo h($shareDescription); ?>">
    <meta name="twitter:image" content="<?php echo h($baseUrl . '/img/whatsapp-preview.jpg'); ?>">
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "WebSite",
        "name": "Cia. Vagalume de Teatro",
        "alternateName": ["Vagalume de Teatro", "Vagalumes"],
        "url": "https://grupovagalume.yzz.me/"
    }
    </script>
    <?php if ($page === 'home'): ?>
    <link rel="preload" as="image" href="<?php echo h($homeHeroImage); ?>" imagesrcset="<?php echo h($homeHeroMobileImage); ?> 840w, <?php echo h($homeHeroImage); ?> 1280w" imagesizes="100vw" fetchpriority="high">
    <?php endif; ?>
    <style>
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            background: #161616;
            color: #fff;
            font-family: Arial, sans-serif;
        }
        body.site-loading { overflow: hidden; }
        .loading-screen {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: grid;
            place-items: center;
            background: #000;
            opacity: 1;
            visibility: visible;
            transition: opacity .45s ease, visibility .45s ease;
        }
        .loading-screen.is-hidden {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }
        .loading-screen img {
            width: clamp(110px, 18vw, 180px);
            height: auto;
            filter: drop-shadow(0 0 12px rgba(255, 217, 0, .22));
            animation: loading-logo 1.4s ease-in-out infinite alternate;
        }
        @keyframes loading-logo {
            from { opacity: .72; transform: scale(.96); }
            to { opacity: 1; transform: scale(1); }
        }
        @media (prefers-reduced-motion: reduce) {
            .loading-screen img { animation: none; }
            .loading-screen { transition-duration: .15s; }
        }
        a { color: inherit; }
        .cabecalho {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 14px 24px;
            background: #000;
            border-bottom: 2px solid #2d2d2d;
        }
        .cabecalho img { width: 90px; height: 90px; object-fit: cover; }
        .barra-ferramentas {
            flex: 1;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
            min-height: 48px;
            padding: 8px 18px;
            background: #000;
            transition: min-height .25s ease, padding .25s ease;
        }
        .barra-ferramentas a {
            padding: 10px 16px;
            border: 1px solid transparent;
            border-radius: 4px;
            color: #fff;
            text-decoration: none;
            text-transform: uppercase;
            font-size: 14px;
            font-weight: bold;
            white-space: nowrap;
            transition: color .2s ease, background .2s ease, box-shadow .2s ease, padding .25s ease, font-size .25s ease;
        }
        .barra-ferramentas a:hover, .barra-ferramentas a:focus-visible {
            color: #000;
            background: #ffd900;
            border-color: #fff28a;
            box-shadow: 0 0 8px #ffd900, 0 0 18px rgba(255, 217, 0, .75);
            outline: none;
        }
        .cabecalho.reduzido .barra-ferramentas { min-height: 38px; padding: 4px 18px; }
        .cabecalho.reduzido .barra-ferramentas a { padding: 6px 12px; font-size: 12px; }
        .menu-grupo { position: relative; }
        .menu-grupo > a { display: block; }
        .submenu-grupo {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 2;
            display: none;
            min-width: 190px;
            margin: 0;
            padding: 6px;
            list-style: none;
            background: #000;
            border: 1px solid #ffd900;
            box-shadow: 0 5px 12px rgba(0, 0, 0, .6);
        }
        .menu-grupo:hover .submenu-grupo, .menu-grupo:focus-within .submenu-grupo { display: block; }
        .submenu-grupo a { display: block; padding: 9px 12px; white-space: nowrap; }
        .submenu-grupo a:hover, .submenu-grupo a:focus-visible {
            color: #000;
            background: #ffd900;
            outline: none;
        }
        .hero { position: relative; overflow: hidden; background: #000; }
        .hero > img {
            display: block;
            width: 100%;
            max-height: 680px;
            object-fit: cover;
            opacity: .8;
            transition: height .35s ease, max-height .35s ease, transform .6s ease;
        }
        .home-page .cabecalho {
            position: fixed;
            top: 0;
            right: 0;
            left: 0;
            background: linear-gradient(180deg, rgba(0, 0, 0, .68), transparent);
            border-bottom: 0;
        }
        .home-page .barra-ferramentas { background: transparent; }
        .home-page .hero > img {
            height: min(100svh, 900px);
            max-height: none;
            object-fit: cover;
        }
        .home-page .hero-text { padding-top: 120px; }
        .home-page.home-scrolled .hero > img { transform: scale(1.08); }
        .hero-text {
            position: absolute;
            inset: 0;
            display: grid;
            align-content: center;
            justify-items: center;
            padding: 20px;
            text-align: center;
            text-shadow: 0 3px 8px #000;
        }
        .hero h1 {
            margin: 0 0 8px;
            color: #ffd900;
            font-size: clamp(42px, 8vw, 82px);
            letter-spacing: 3px;
        }
        .hero p { margin: 0; font-size: clamp(18px, 3vw, 30px); font-weight: bold; }
        .home-section {
            width: min(100% - 32px, 1180px);
            margin: 0 auto;
            padding: 48px 0;
        }
        .home-section-heading {
            margin: 0 0 28px;
            color: #fff;
            font-size: clamp(23px, 4vw, 30px);
            font-weight: normal;
            letter-spacing: 3px;
            text-transform: uppercase;
        }
        .home-section-heading::after {
            display: block;
            width: 58px;
            height: 2px;
            margin-top: 10px;
            background: #ffd900;
            content: "";
        }
        .home-cards {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }
        .home-card {
            position: relative;
            display: flex;
            min-height: 230px;
            overflow: hidden;
            align-items: flex-end;
            background: #000;
            border: 1px solid #333;
            color: #fff;
            text-decoration: none;
        }
        .home-card > img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .58;
            transition: opacity .25s ease, transform .35s ease;
        }
        .home-card:hover > img, .home-card:focus-visible > img {
            opacity: .78;
            transform: scale(1.04);
        }
        .home-card:focus-visible { outline: 2px solid #ffd900; outline-offset: 3px; }
        .home-card-content {
            position: relative;
            z-index: 1;
            width: 100%;
            padding: 20px;
            background: linear-gradient(transparent, rgba(0, 0, 0, .92) 42%);
        }
        .home-card-content time {
            display: block;
            margin-bottom: 8px;
            color: #ffd900;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .home-card-content h3 { margin: 0 0 8px; font-size: 20px; }
        .home-card-content p { margin: 0; color: #ddd; line-height: 1.4; }
        .home-gallery-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .home-gallery-photo {
            position: relative;
            display: block;
            min-width: 0;
            overflow: hidden;
            aspect-ratio: 1.5 / 1;
            background: #090909;
            border: 1px solid #333;
            color: #fff;
            text-decoration: none;
        }
        .home-gallery-photo img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .35s ease; }
        .home-gallery-photo:hover img, .home-gallery-photo:focus-visible img { transform: scale(1.03); }
        .home-gallery-photo:focus-visible { outline: 2px solid #ffd900; outline-offset: 3px; }
        .home-gallery-photo span {
            position: absolute;
            right: 0;
            bottom: 0;
            left: 0;
            overflow: hidden;
            padding: 18px 12px 10px;
            background: linear-gradient(transparent, rgba(0, 0, 0, .85));
            color: #fff;
            font-size: 13px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .home-more {
            display: inline-block;
            margin-top: 22px;
            padding: 10px 16px;
            border: 1px solid #ffd900;
            color: #ffd900;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            text-transform: uppercase;
            transition: color .2s ease, background .2s ease;
        }
        .home-more:hover, .home-more:focus-visible { background: #ffd900; color: #000; outline: none; }
        .section {
            width: min(100% - 32px, 1180px);
            margin: 0 auto;
            padding: 56px 0;
        }
        .agenda-page { background: #161616; color: #fff; }
        .agenda-content { width: min(84% , 1330px); margin: 0 auto; padding: 44px 0 64px; }
        .agenda-block + .agenda-block { margin-top: 76px; }
        .agenda-heading {
            position: relative;
            margin: 0 0 38px;
            color: #ffd900;
            font-size: clamp(20px, 2.2vw, 28px);
            font-weight: 400;
            letter-spacing: .2em;
            text-transform: uppercase;
        }
        .agenda-heading::after {
            position: absolute;
            bottom: -12px;
            left: 0;
            width: 76px;
            height: 2px;
            background: #ffd900;
            content: "";
        }
        .agenda-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 28px 30px; }
        .agenda-card {
            position: relative;
            display: block;
            min-height: 274px;
            overflow: hidden;
            background: #333;
            color: #fff;
            text-decoration: none;
            isolation: isolate;
        }
        .agenda-card::before {
            position: absolute;
            z-index: -1;
            inset: 0;
            background: linear-gradient(90deg, rgba(0, 0, 0, .68), rgba(0, 0, 0, .12)), linear-gradient(0deg, rgba(0, 0, 0, .35), transparent 70%);
            content: "";
        }
        .agenda-card > img { position: absolute; z-index: -2; inset: 0; width: 100%; height: 100%; object-fit: cover; transition: transform .3s ease; }
        .agenda-card:hover > img, .agenda-card:focus-visible > img { transform: scale(1.05); }
        .agenda-card:focus-visible { outline: 3px solid #ffd900; outline-offset: 3px; }
        .agenda-card-copy { display: block; padding: 32px 30px 70px; }
        .agenda-card time { display: block; margin-bottom: 4px; font-size: clamp(18px, 1.7vw, 25px); font-weight: 800; text-transform: uppercase; }
        .agenda-card h3 { margin: 0 0 6px; font-size: clamp(16px, 1.4vw, 20px); font-weight: 400; line-height: 1.3; }
        .agenda-card .agenda-location { margin: 0; font-size: 12px; letter-spacing: .1em; text-transform: uppercase; }
        .agenda-more {
            position: absolute;
            bottom: 0;
            left: 30px;
            padding: 15px 20px;
            background: #ffd900;
            color: #000;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            transition: background .2s ease;
        }
        .agenda-card:hover .agenda-more, .agenda-card:focus-visible .agenda-more { background: #fff28a; }
        .agenda-empty { min-height: 44px; margin: 0; color: #ddd; }
        .agenda-pagination { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 32px; }
        .agenda-pagination a, .agenda-pagination span {
            display: grid;
            min-width: 40px;
            min-height: 40px;
            padding: 0 13px;
            place-items: center;
            background: #242424;
            color: #fff;
            border: 1px solid #444;
            font-weight: 700;
            text-decoration: none;
        }
        .agenda-pagination .current { background: #ffd900; color: #000; border-color: #ffd900; }
        .agenda-pagination a:hover, .agenda-pagination a:focus-visible { border-color: #ffd900; outline: none; }
        .news-page { background: #161616; color: #fff; }
        .visually-hidden {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            clip-path: inset(50%);
        }
        .news-content { width: min(84%, 1330px); margin: 0 auto; padding: 44px 0 64px; }
        .news-search {
            display: block;
            width: min(100%, 620px);
            margin: 0 0 28px;
            padding: 14px 18px;
            border: 1px solid #555;
            border-left: 3px solid #ffd900;
            border-radius: 0;
            background: #090909;
            color: #fff;
            font: inherit;
        }
        .news-search::placeholder { color: #aaa; }
        .news-search:focus { border-color: #ffd900; outline: 2px solid rgba(255, 217, 0, .35); outline-offset: 2px; }
        .news-list { display: grid; gap: 24px; }
        .news-row {
            display: grid;
            grid-template-columns: minmax(240px, 34%) minmax(0, 1fr);
            min-height: 260px;
            overflow: hidden;
            background: #090909;
            border: 1px solid #333;
        }
        .news-row[hidden] { display: none; }
        .news-row > img { display: block; width: 100%; height: 100%; min-height: 260px; object-fit: cover; }
        .news-row-content { display: flex; flex-direction: column; align-items: flex-start; padding: clamp(20px, 3vw, 36px); }
        .news-row time { margin-bottom: 10px; color: #ffd900; font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .news-row h2 { margin: 0 0 12px; color: #fff; font-size: clamp(21px, 2.5vw, 30px); line-height: 1.2; }
        .news-row p { margin: 0; color: #ddd; font-size: 16px; line-height: 1.6; }
        .news-row .button { margin-top: auto; }
        .news-empty { color: #ddd; }
        .event-detail { width: min(100% - 32px, 1000px); margin: 0 auto; padding: 48px 0 64px; color: #fff; }
        .event-detail img { display: block; width: 100%; max-height: 580px; object-fit: cover; }
        .event-detail h1 { margin: 24px 0 12px; font-size: clamp(28px, 5vw, 46px); }
        .event-detail p { color: #ddd; font-size: 18px; line-height: 1.7; }
        .event-detail .event-meta { color: #ffd900; }
        .event-info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin: 24px 0; }
        .event-info { min-width: 0; padding: 16px 18px; background: #090909; border: 1px solid #383838; border-left: 3px solid #ffd900; }
        .event-info dt { margin-bottom: 6px; color: #aaa; font-size: 12px; font-weight: bold; letter-spacing: .08em; text-transform: uppercase; }
        .event-info dd { margin: 0; color: #fff; line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }
        .event-description { margin: 24px 0; padding: 22px 24px; background: #090909; border: 1px solid #333; border-radius: 4px; }
        .event-description p { margin: 0; }
        .event-ticket-button { margin: 0 0 20px; }
        .section h2 {
            margin: 0 0 30px;
            color: #ffd900;
            text-align: center;
            font-size: clamp(30px, 5vw, 46px);
        }
        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
        }
        .card {
            overflow: hidden;
            background: #000;
            border: 2px solid #2d2d2d;
        }
        .card img {
            display: block;
            width: 100%;
            height: 210px;
            object-fit: cover;
        }
        .card-content { padding: 18px; }
        .card h3 { margin: 0 0 10px; color: #ffd900; font-size: 21px; }
        .card time, .muted { color: #ddd; }
        .card p { color: #ddd; line-height: 1.5; }
        .shows-section { width: min(84%, 1330px); padding: 44px 0 64px; }
        .show-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 580px));
            justify-content: center;
            gap: 28px;
        }
        .show-card {
            position: relative;
            display: flex;
            min-height: 380px;
            overflow: hidden;
            align-items: flex-end;
            aspect-ratio: 1 / 1;
            background: #090909;
            border: 1px solid #333;
            isolation: isolate;
            transition: border-color .25s ease, box-shadow .25s ease;
        }
        .show-card:hover { border-color: #ffd900; box-shadow: 0 0 18px rgba(255, 217, 0, .25); }
        .show-card > img {
            position: absolute;
            z-index: -1;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .78;
            transition: opacity .25s ease, transform .35s ease;
        }
        .show-card:hover > img { opacity: .9; transform: scale(1.04); }
        .show-card::before {
            position: absolute;
            z-index: 0;
            inset: 0;
            background: linear-gradient(180deg, transparent 20%, rgba(0, 0, 0, .88) 100%);
            content: "";
        }
        .show-card-content { position: relative; z-index: 1; width: 100%; padding: clamp(24px, 4vw, 40px); }
        .show-card h2 { margin: 0 0 18px; color: #fff; font-size: clamp(30px, 5vw, 48px); }
        .show-card .button { margin: 0; }
        .show-empty { color: #ddd; }
        .show-detail { width: min(100% - 32px, 1000px); }
        .gallery { grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
        .gallery .card img { height: 220px; }
        .gallery-page { background: #161616; color: #fff; }
        .gallery-page .section { width: min(80% , 1240px); padding-top: 64px; }
        .gallery-page .section h2 {
            margin-bottom: 48px;
            color: #ffd900;
            text-align: left;
            font-size: clamp(20px, 2.2vw, 28px);
            font-weight: 400;
            letter-spacing: .2em;
            text-transform: uppercase;
        }
        .gallery-page .section h2::after {
            display: block;
            width: 76px;
            height: 2px;
            margin-top: 12px;
            background: #ffd900;
            content: "";
        }
        .gallery-page .gallery { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0; }
        .gallery-page .gallery .card { position: relative; border: 0; background: #000; transition: box-shadow .25s ease; }
        .gallery-page .gallery .card:hover { box-shadow: inset 0 0 14px rgba(255, 217, 0, .55); }
        .gallery-page .gallery .card-content { display: none; }
        .gallery-page .gallery-photo img { height: auto; aspect-ratio: 1.5 / 1; }
        .gallery-photo {
            position: relative;
            display: block;
            width: 100%;
            overflow: hidden;
            padding: 0;
            border: 0;
            background: transparent;
            cursor: zoom-in;
        }
        .gallery-photo:focus-visible { outline: 3px solid #ffd900; outline-offset: -3px; }
        .gallery-photo img { height: 100%; aspect-ratio: 1.5 / 1; object-fit: cover; opacity: 1; transition: transform .3s ease, filter .3s ease; }
        .gallery-photo:hover img, .gallery-photo:focus-visible img { filter: brightness(1.08); transform: scale(1.04); }
        .gallery-page .gallery-photo:hover { box-shadow: 0 0 15px rgba(255, 217, 0, .6); }
        .image-viewer {
            width: min(94vw, 1100px);
            max-width: none;
            max-height: 92vh;
            padding: 48px 16px 16px;
            border: 1px solid #ffd900;
            background: #080808;
            color: #fff;
        }
        .image-viewer::backdrop { background: rgba(0, 0, 0, .88); }
        .image-viewer img { display: block; max-width: 100%; max-height: 78vh; margin: auto; object-fit: contain; }
        .image-viewer .viewer-caption { padding-top: 12px; color: #ffd900; text-align: center; }
        .image-viewer-close {
            position: absolute;
            top: 8px;
            right: 12px;
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: #ffd900;
            color: #000;
            font-size: 24px;
            cursor: pointer;
        }
        .about {
            padding: 46px 20px;
            background: #000;
            text-align: center;
        }
        .about h2 { margin: 0 0 12px; color: #ffd900; }
        .about p { max-width: 720px; margin: auto; color: #ddd; line-height: 1.6; }
        .admin-area { width: min(100% - 32px, 1000px); margin: 0 auto; padding: 36px 0 64px; }
        .admin-area h1, .admin-area h2 { color: #ffd900; }
        .admin-area h1 { text-align: center; }
        .panel, .admin-form, .admin-item { padding: 20px; background: #090909; border: 1px solid #383838; }
        .panel { max-width: 520px; margin: 40px auto; }
        .admin-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; }
        .admin-form { margin-bottom: 24px; }
        .admin-form label { display: block; margin: 12px 0 6px; color: #ddd; font-size: 13px; font-weight: bold; }
        .admin-form input, .admin-form textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #4b4b4b;
            border-radius: 3px;
            background: #161616;
            color: #fff;
            font: inherit;
        }
        .admin-form input:focus, .admin-form textarea:focus { border-color: #ffd900; outline: 2px solid rgba(255, 217, 0, .18); }
        .admin-form textarea { min-height: 90px; resize: vertical; }
        .admin-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        .admin-toolbar form { margin: 0; }
        .admin-toolbar .button { margin: 0; }
        .admin-stats {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 10px;
            margin: 18px 0 28px;
        }
        .admin-stat {
            padding: 16px;
            background: #090909;
            border: 1px solid #383838;
            border-top: 3px solid #ffd900;
        }
        .admin-stat strong { display: block; color: #ffd900; font-size: 28px; }
        .admin-stat span { color: #bbb; font-size: 12px; text-transform: uppercase; }
        .admin-grid > section { min-width: 0; }
        .admin-grid > section > h2 { margin: 0 0 12px; font-size: 18px; }
        .button {
            display: inline-block;
            margin-top: 14px;
            padding: 10px 14px;
            border: 0;
            border-radius: 4px;
            background: #ffd900;
            color: #000;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }
        .admin-list { display: grid; gap: 10px; margin: 12px 0 30px; }
        .admin-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .admin-item p { margin: 4px 0; color: #ddd; }
        .admin-manager {
            margin: 18px 0;
            border: 1px solid #383838;
            background: #090909;
        }
        .admin-manager summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 18px;
            color: #ffd900;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
        }
        .admin-manager summary::marker { color: #ffd900; }
        .admin-manager-count {
            min-width: 34px;
            padding: 5px 8px;
            border-radius: 20px;
            background: #ffd900;
            color: #000;
            text-align: center;
            font-size: 12px;
        }
        .admin-manager .admin-list { margin: 0; padding: 14px; }
        .admin-manager .admin-form { display: grid; grid-template-columns: minmax(0, 1fr) 150px; align-items: start; gap: 16px; margin: 0; }
        .admin-manager .admin-form form:first-child { min-width: 0; }
        .admin-manager .admin-form form:last-child { align-self: end; }
        .admin-manager .admin-form form:last-child .button { width: 100%; }
        .admin-section-title { margin: 28px 0 14px; }
        .delete-button { margin: 0; background: #a52c2c; color: #fff; }
        .notice { margin: 18px 0; padding: 12px 16px; background: #282300; border: 1px solid #ffd900; }
        footer { display: grid; justify-items: center; gap: 12px; padding: 32px 24px; background: #000; color: #aaa; text-align: center; }
        .footer-social-heading { margin: 0; color: #fff; font-size: 18px; font-weight: 600; }
        .footer-instagram {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border-radius: 12px;
            background: #ffd900;
            color: #000;
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .footer-instagram:hover, .footer-instagram:focus-visible {
            transform: translateY(-2px);
            box-shadow: 0 0 12px rgba(255, 217, 0, .7);
            outline: 2px solid #fff;
            outline-offset: 3px;
        }
        .footer-instagram svg { width: 25px; height: 25px; fill: currentColor; }
        .footer-handle { color: #ffd900; font-weight: bold; text-decoration: none; }
        .footer-handle:hover, .footer-handle:focus-visible { text-decoration: underline; }
        .footer-credit { display: grid; justify-items: center; gap: 8px; margin-top: 12px; color: #aaa; font-size: 13px; }
        .footer-credit img {
            display: block;
            width: 88px;
            height: 88px;
            border-radius: 50%;
            object-fit: cover;
            object-position: center;
        }
        .content-reading, .content-history, .content-contact, .content-participations {
            width: min(100% - 32px, 900px);
            margin: 0 auto;
            padding: 48px 0 64px;
        }
        .content-reading h1, .content-history h1, .content-contact h1, .content-participations h1 {
            color: #ffd900;
            text-align: center;
            font-size: clamp(30px, 5vw, 48px);
        }
        .content-reading { max-width: 960px; }
        .content-reading time {
            display: block;
            width: fit-content;
            margin: 0 auto 14px;
            padding: 8px 14px;
            border: 1px solid rgba(255, 217, 0, .45);
            border-radius: 999px;
            background: rgba(255, 217, 0, .08);
            color: #ffd900;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: .06em;
        }
        .content-reading h1 { margin: 0 auto 28px; max-width: 820px; line-height: 1.15; }
        .content-reading > img {
            display: block;
            width: 100%;
            max-height: 620px;
            border: 1px solid #383838;
            border-radius: 8px;
            object-fit: cover;
            box-shadow: 0 16px 42px rgba(0, 0, 0, .42);
        }
        .content-reading .text-panel {
            max-width: 820px;
            margin: 28px auto 0;
            padding: clamp(20px, 4vw, 36px);
            border: 1px solid #373737;
            border-left: 3px solid #ffd900;
            border-radius: 6px;
            background: linear-gradient(145deg, #111, #080808);
        }
        .content-reading .text-panel p { margin: 0; }
        .text-panel { margin-top: 24px; padding: 24px; background: #000; border: 2px solid #2d2d2d; }
        .text-panel h2 { color: #ffd900; }
        .text-panel p { color: #ddd; font-size: 18px; line-height: 1.7; }
        .contact-card {
            position: relative;
            max-width: 1280px;
            margin: 0 auto;
            padding: clamp(24px, 5vw, 48px);
            background: #101010;
            border: 1px solid rgba(255, 217, 0, .42);
            border-radius: 8px;
            box-shadow: 0 0 14px rgba(255, 217, 0, .16), 0 0 34px rgba(255, 217, 0, .08);
            animation: contact-glow 3.2s ease-in-out infinite alternate;
        }
        .contact-card > h1 { margin: 0 0 30px; }
        .contact-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: stretch; gap: clamp(24px, 4vw, 40px); }
        .contact-photo { display: block; width: 100%; height: 100%; min-height: 520px; object-fit: cover; border: 1px solid #383838; border-radius: 4px; }
        @keyframes contact-glow {
            from { box-shadow: 0 0 12px rgba(255, 217, 0, .14), 0 0 28px rgba(255, 217, 0, .06); }
            to { box-shadow: 0 0 22px rgba(255, 217, 0, .28), 0 0 48px rgba(255, 217, 0, .12); }
        }
        .contact-logo { display: block; width: 96px; height: 96px; margin: 0 auto 18px; object-fit: contain; }
        .contact-intro { margin: 0 0 28px; color: #aaa; text-align: left; }
        .form-contact { display: grid; gap: 22px; width: 100%; margin: 0; }
        .form-contact label { display: grid; gap: 8px; color: #ddd; font-size: 14px; }
        .form-contact input, .form-contact textarea {
            width: 100%; min-height: 48px; padding: 12px 14px; border: 1px solid #484848; border-radius: 3px;
            background: #080808; color: #fff; font: inherit;
        }
        .form-contact textarea { min-height: 140px; resize: vertical; }
        .form-contact input:focus, .form-contact textarea:focus { border-color: #ffd900; outline: 2px solid rgba(255, 217, 0, .25); }
        .form-contact button {
            justify-self: start;
            margin-top: 6px;
            padding: 12px 22px;
            border: 1px solid #ffd900;
            border-radius: 3px;
            background: #ffd900;
            color: #000;
            font-weight: bold;
            cursor: pointer;
            transition: background .2s ease, color .2s ease, box-shadow .2s ease;
        }
        .form-contact button:hover, .form-contact button:focus-visible {
            background: transparent;
            color: #ffd900;
            box-shadow: 0 0 12px rgba(255, 217, 0, .35);
            outline: none;
        }
        @media (prefers-reduced-motion: reduce) {
            .contact-card { animation: none; }
        }
        .history-page { width: min(100% - 32px, 1200px); margin: 0 auto; padding: 48px 0 64px; }
        .history-page-heading { display: flex; align-items: center; gap: 16px; margin: 0 0 28px; }
        .history-page-heading img { width: 58px; height: 58px; object-fit: contain; }
        .history-page-heading h1 {
            position: relative;
            margin: 0;
            padding-bottom: 12px;
            color: #ffd900;
            font-size: clamp(22px, 3vw, 32px);
            font-weight: 400;
            letter-spacing: .18em;
            text-transform: uppercase;
        }
        .history-page-heading h1::after { position: absolute; bottom: 0; left: 0; width: 76px; height: 2px; background: #ffd900; content: ""; }
        .history-feature-photo { display: block; width: 100%; max-height: 620px; aspect-ratio: 1.5 / 1; border: 1px solid #383838; object-fit: cover; }
        .history-article { width: 100%; margin: 0 auto; padding: 28px 0 0; }
        .history-article .text-panel { margin-top: 0; }
        .history-article .text-panel + .text-panel { margin-top: 20px; }
        .participation-list { display: grid; gap: 16px; margin-top: 28px; }
        .participation-item { padding: 22px 24px; background: #090909; border: 1px solid #383838; border-left: 3px solid #ffd900; }
        .participation-item h2 { margin: 0 0 8px; color: #ffd900; font-size: 20px; }
        .participation-item p { margin: 0; color: #ddd; line-height: 1.65; }
        @media (max-width: 760px) {
            .contact-layout { grid-template-columns: 1fr; }
            .contact-photo { min-height: 0; height: clamp(220px, 58vw, 360px); }
            .contact-intro { text-align: center; }
        }
        .skoliosys-page { background: #080808; color: #fff; font-family: Arial, Helvetica, sans-serif; }
        .skoliosys-page .sk-title span, .skoliosys-page .sk-date { color: #b000ff; }
        .skoliosys-hero { min-height: 75vh; display: grid; place-content: center; text-align: center; background: radial-gradient(circle, #30103d, #080808 70%); }
        .skoliosys-hero h1 { font-size: clamp(56px, 12vw, 140px); letter-spacing: 8px; }
        .skoliosys-hero p { color: #bbb; letter-spacing: 5px; }
        .skoliosys-page .sk-section { width: min(100% - 40px, 1100px); margin: auto; padding: 64px 0; }
        .sk-title { margin-bottom: 32px; text-transform: uppercase; letter-spacing: 3px; }
        .sk-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
        .sk-card, .sk-song { padding: 20px; background: #111; border: 1px solid #292929; }
        .sk-song, .sk-show { display: flex; justify-content: space-between; gap: 16px; padding: 18px; border-bottom: 1px solid #292929; }
        .sk-social { display: inline-block; margin: 12px; padding: 12px 20px; border: 1px solid #333; color: #fff; text-decoration: none; }
        .skoliosys-page footer { background: transparent; border-top: 1px solid #222; }
        @media (max-width: 900px) {
            .agenda-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
            .gallery-page .gallery { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 600px) {
            .cabecalho { flex-wrap: wrap; padding: 10px 12px; }
            .barra-ferramentas { flex-wrap: wrap; flex-shrink: 1; gap: 2px; padding: 8px 12px; }
            .barra-ferramentas a { padding: 8px; font-size: 11px; }
            .home-page .cabecalho { gap: 8px; padding: 8px 10px; }
            .home-page .cabecalho img { width: 64px; height: 64px; }
            .home-page .barra-ferramentas { min-height: 0; padding: 4px; }
            .home-page .barra-ferramentas a { padding: 7px 8px; font-size: 10px; }
            .home-page .hero > img { height: 78svh; min-height: 520px; max-height: none; object-fit: cover; }
            .home-page .hero-text { padding: 100px 12px 20px; }
            .home-gallery-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
            .home-gallery-photo { aspect-ratio: 1 / 1; }
            .section, .admin-area { width: min(100% - 24px, 600px); }
            .shows-section { width: min(100% - 24px, 600px); padding-top: 32px; }
            .show-grid { grid-template-columns: minmax(0, 1fr); gap: 18px; }
            .show-card { min-height: 320px; }
            .news-content { width: min(100% - 32px, 600px); padding-top: 32px; }
            .news-row { grid-template-columns: 1fr; }
            .news-row > img { height: 190px; min-height: 0; }
            .news-row-content { min-height: 230px; padding: 20px; }
            .contact-card { padding: 22px 18px; }
            .contact-card > h1 { margin-bottom: 22px; }
            .contact-photo { height: 230px; }
            .history-article { padding-top: 32px; }
            .gallery-page .section { width: min(100% - 32px, 600px); padding-top: 40px; }
            .gallery-page .section h2 { margin-bottom: 32px; }
            .agenda-content { width: min(100% - 32px, 520px); padding-top: 32px; }
            .agenda-block + .agenda-block { margin-top: 48px; }
            .agenda-heading { margin-bottom: 30px; font-size: 19px; letter-spacing: .14em; }
            .agenda-cards { grid-template-columns: 1fr; gap: 18px; }
            .agenda-card { min-height: 250px; }
            .agenda-card-copy { padding: 26px 20px 68px; }
            .agenda-more { left: 20px; }
            .agenda-pagination { gap: 8px; }
            .admin-item { align-items: flex-start; flex-direction: column; }
            .admin-toolbar { align-items: stretch; flex-direction: column-reverse; }
            .admin-toolbar form { width: 100%; }
            .admin-toolbar .button { width: 100%; text-align: center; }
            .admin-stats { grid-template-columns: repeat(2, 1fr); }
            .admin-manager .admin-form { grid-template-columns: 1fr; }
            .hero > img {
                width: 100%;
                height: auto;
                max-height: none;
                object-fit: contain;
                opacity: .9;
            }
            .hero-text { padding: 12px; }
            .hero h1 { font-size: clamp(32px, 10vw, 52px); letter-spacing: 1px; }
            .hero p { font-size: clamp(16px, 4vw, 22px); }
            .home-section { width: min(100% - 24px, 600px); padding: 34px 0; }
            .home-section-heading { margin-bottom: 20px; font-size: 21px; letter-spacing: 2px; }
            .home-cards { grid-template-columns: 1fr; gap: 14px; }
            .home-card { min-height: 210px; }
            .cards { grid-template-columns: 1fr; }
            .card img { height: auto; aspect-ratio: 4 / 3; object-fit: cover; }
            .gallery { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
            .gallery .card img { height: auto; aspect-ratio: 1 / 1; object-fit: contain; }
            .gallery-page .gallery { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="<?php echo h(($page === 'home' ? 'site-loading ' : '') . ($page === 'skoliosys' ? 'skoliosys-page ' : '') . ($page === 'home' ? 'home-page ' : '') . ($page === 'agenda' ? 'agenda-page ' : '') . ($page === 'noticias' ? 'news-page ' : '') . ($page === 'galeria' ? 'gallery-page' : '')); ?>">
    <?php if ($page === 'home'): ?>
    <div class="loading-screen" role="status" aria-label="Carregando imagens">
        <img src="img/logo-optimized.png" width="180" height="180" alt="Vagalumes" decoding="async">
    </div>
    <?php endif; ?>
    <header class="cabecalho">
        <img src="img/logo-optimized.png" width="180" height="180" alt="Logo Vagalumes" decoding="async">
        <nav class="barra-ferramentas" aria-label="Navegação principal">
            <a href="index.php?pagina=home">home</a>
            <div class="menu-grupo">
                <a href="index.php?pagina=historia">Sobre o grupo</a>
                <ul class="submenu-grupo">
                    <li><a href="index.php?pagina=historia">História do grupo</a></li>
                    <li><a href="index.php?pagina=apresentacoes">Espetáculos</a></li>
                    <li><a href="index.php?pagina=galeria">Galeria</a></li>
                </ul>
            </div>
            <a href="index.php?pagina=agenda">agenda</a>
            <a href="index.php?pagina=noticias">notícias</a>
            <a href="index.php?pagina=contato">contato</a>
        </nav>
    </header>

    <?php if ($isAdminPage): ?>
        <main class="admin-area">
            <a class="button" href="index.php">Voltar ao site</a>
            <h1>Painel de gerenciamento</h1>
            <?php if ($message !== ''): ?>
                <p class="notice" role="status"><?php echo h($message); ?></p>
            <?php endif; ?>

            <?php if (!$isAuthenticated): ?>
                <section class="panel">
                    <?php if ($store['password_hash'] === null): ?>
                        <h2>Crie a senha do painel</h2>
                        <?php if ($canSetupAdmin): ?>
                        <p>Use a chave de configuração definida no servidor para criar a senha inicial.</p>
                        <form class="admin-form" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="setup">
                            <label for="setup-key">Chave de configuração</label>
                            <input id="setup-key" type="password" name="setup_key" autocomplete="off" required>
                            <label for="password">Nova senha (mínimo de 10 caracteres)</label>
                            <input id="password" type="password" name="password" minlength="10" autocomplete="new-password" required>
                            <label for="password_confirmation">Confirme a senha</label>
                            <input id="password_confirmation" type="password" name="password_confirmation" minlength="10" autocomplete="new-password" required>
                            <button class="button" type="submit">Criar senha e entrar</button>
                        </form>
                        <?php else: ?>
                        <p class="notice" role="status">A configuração inicial está bloqueada. O administrador do servidor precisa definir <code>VAGALUMES_ADMIN_SETUP_KEY</code> com pelo menos 32 caracteres no ambiente do PHP.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <h2>Entre no painel</h2>
                        <form class="admin-form" method="post">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="login">
                            <label for="password">Senha</label>
                            <input id="password" type="password" name="password" autocomplete="current-password" required>
                            <button class="button" type="submit">Entrar</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <div class="admin-toolbar">
                    <a class="button" href="index.php">Ver site</a>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="action" value="logout">
                        <button class="button" type="submit">Sair do painel</button>
                    </form>
                </div>
                <div class="admin-stats" aria-label="Resumo do conteúdo">
                    <div class="admin-stat"><strong><?php echo count($store['events']); ?></strong><span>Eventos</span></div>
                    <div class="admin-stat"><strong><?php echo count($store['news']); ?></strong><span>Notícias</span></div>
                    <div class="admin-stat"><strong><?php echo count($store['presentations']); ?></strong><span>Apresentações</span></div>
                    <div class="admin-stat"><strong><?php echo count($store['gallery']); ?></strong><span>Fotos</span></div>
                    <div class="admin-stat"><strong><?php echo count($store['messages']); ?></strong><span>Mensagens</span></div>
                </div>

                <h2 class="admin-section-title">Adicionar conteúdo</h2>
                <div class="admin-grid">
                    <section>
                        <h2>Adicionar evento à agenda</h2>
                        <form class="admin-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="section" value="event">
                            <label for="event-title">Título</label><input id="event-title" name="title" maxlength="120" required>
                            <label for="event-date">Data</label><input id="event-date" name="date" type="date" required>
                            <label for="event-location">Local</label><input id="event-location" name="location" maxlength="120" required>
                            <label for="event-ticket-url">Link para participar/comprar (opcional)</label><input id="event-ticket-url" name="ticket_url" type="url" maxlength="2048" placeholder="https://...">
                            <label for="event-price">Preço (opcional)</label><input id="event-price" name="price" maxlength="80" placeholder="Ex.: Entrada gratuita ou R$ 20">
                            <label for="event-classification">Classificação indicativa (opcional)</label><input id="event-classification" name="classification" maxlength="60" placeholder="Ex.: Livre ou 12 anos">
                            <label for="event-actors">Atores (opcional)</label><textarea id="event-actors" name="actors" maxlength="500" placeholder="Separe os nomes por vírgula"></textarea>
                            <label for="event-description">Descrição</label><textarea id="event-description" name="description" maxlength="1000"></textarea>
                            <label for="event-image">Imagem (opcional)</label><input id="event-image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp">
                            <button class="button" type="submit">Adicionar à agenda</button>
                        </form>
                    </section>
                    <section>
                        <h2>Adicionar notícia</h2>
                        <form class="admin-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="section" value="news">
                            <label for="news-title">Título</label><input id="news-title" name="title" maxlength="120" required>
                            <label for="news-date">Data</label><input id="news-date" name="date" type="date" required>
                            <label for="news-description">Texto</label><textarea id="news-description" name="description" maxlength="2000" required></textarea>
                            <label for="news-image">Imagem (opcional)</label><input id="news-image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp">
                            <button class="button" type="submit">Adicionar notícia</button>
                        </form>
                    </section>
                    <section>
                        <h2>Adicionar espetáculo</h2>
                        <form class="admin-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="section" value="presentation">
                            <label for="presentation-title">Nome do espetáculo</label><input id="presentation-title" name="title" maxlength="120" required>
                            <label for="presentation-date">Data (opcional)</label><input id="presentation-date" name="date" maxlength="30" placeholder="Ex.: 15/12/2026">
                            <label for="presentation-location">Local (opcional)</label><input id="presentation-location" name="location" maxlength="120">
                            <label for="presentation-description">Informações da peça</label><textarea id="presentation-description" name="description" maxlength="1000"></textarea>
                            <label for="presentation-image">Imagem (opcional)</label><input id="presentation-image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp">
                            <button class="button" type="submit">Adicionar espetáculo</button>
                        </form>
                    </section>
                    <section>
                        <h2>Adicionar foto à galeria</h2>
                        <form class="admin-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="section" value="gallery">
                            <label for="gallery-title">Descrição (opcional)</label><input id="gallery-title" name="title" maxlength="120">
                            <label for="gallery-image">Imagem (máximo de 8 MB)</label><input id="gallery-image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required>
                            <button class="button" type="submit">Adicionar à galeria</button>
                        </form>
                    </section>
                </div>

                <?php
                $adminCollections = [
                    'event' => ['events', 'Agenda'],
                    'news' => ['news', 'Notícias'],
                    'presentation' => ['presentations', 'Espetáculos'],
                    'gallery' => ['gallery', 'Galeria'],
                ];
                foreach ($adminCollections as $sectionKey => [$collectionKey, $collectionTitle]):
                ?>
                    <details class="admin-manager" open>
                        <summary>
                            <span>Gerenciar <?php echo h($collectionTitle); ?></span>
                            <span class="admin-manager-count"><?php echo count($store[$collectionKey]); ?></span>
                        </summary>
                    <div class="admin-list">
                        <?php if (count($store[$collectionKey]) === 0): ?>
                            <p class="muted">Ainda não há itens nesta seção.</p>
                        <?php endif; ?>
                        <?php foreach (array_reverse($store[$collectionKey]) as $item): ?>
                            <section class="admin-form">
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="section" value="<?php echo h($sectionKey); ?>">
                                    <input type="hidden" name="id" value="<?php echo h((string) $item['id']); ?>">
                                    <?php if ($sectionKey === 'gallery'): ?>
                                        <label for="caption-<?php echo h((string) $item['id']); ?>">Descrição</label>
                                        <input id="caption-<?php echo h((string) $item['id']); ?>" name="title" maxlength="120" value="<?php echo h((string) ($item['caption'] ?? '')); ?>">
                                    <?php else: ?>
                                        <label for="title-<?php echo h((string) $item['id']); ?>">Título</label>
                                        <input id="title-<?php echo h((string) $item['id']); ?>" name="title" maxlength="120" value="<?php echo h((string) $item['title']); ?>" required>
                                        <label for="date-<?php echo h((string) $item['id']); ?>">Data</label>
                                        <input id="date-<?php echo h((string) $item['id']); ?>" name="date" maxlength="30" value="<?php echo h((string) $item['date']); ?>" <?php if ($sectionKey !== 'presentation'): ?>required<?php endif; ?>>
                                        <?php if ($sectionKey === 'event' || $sectionKey === 'presentation'): ?>
                                            <label for="location-<?php echo h((string) $item['id']); ?>">Local</label>
                                            <input id="location-<?php echo h((string) $item['id']); ?>" name="location" maxlength="120" value="<?php echo h((string) $item['location']); ?>" <?php if ($sectionKey !== 'presentation'): ?>required<?php endif; ?>>
                                        <?php endif; ?>
                                        <?php if ($sectionKey === 'event'): ?>
                                            <label for="ticket-url-<?php echo h((string) $item['id']); ?>">Link para participar/comprar (opcional)</label>
                                            <input id="ticket-url-<?php echo h((string) $item['id']); ?>" name="ticket_url" type="url" maxlength="2048" value="<?php echo h((string) ($item['ticket_url'] ?? '')); ?>" placeholder="https://...">
                                            <label for="price-<?php echo h((string) $item['id']); ?>">Preço (opcional)</label>
                                            <input id="price-<?php echo h((string) $item['id']); ?>" name="price" maxlength="80" value="<?php echo h((string) ($item['price'] ?? '')); ?>" placeholder="Ex.: Entrada gratuita ou R$ 20">
                                            <label for="classification-<?php echo h((string) $item['id']); ?>">Classificação indicativa (opcional)</label>
                                            <input id="classification-<?php echo h((string) $item['id']); ?>" name="classification" maxlength="60" value="<?php echo h((string) ($item['classification'] ?? '')); ?>" placeholder="Ex.: Livre ou 12 anos">
                                            <label for="actors-<?php echo h((string) $item['id']); ?>">Atores (opcional)</label>
                                            <textarea id="actors-<?php echo h((string) $item['id']); ?>" name="actors" maxlength="500" placeholder="Separe os nomes por vírgula"><?php echo h((string) ($item['actors'] ?? '')); ?></textarea>
                                        <?php endif; ?>
                                        <label for="description-<?php echo h((string) $item['id']); ?>"><?php echo $sectionKey === 'presentation' ? 'Informações da peça' : 'Descrição'; ?></label>
                                        <textarea id="description-<?php echo h((string) $item['id']); ?>" name="description" maxlength="<?php echo $sectionKey === 'news' ? '2000' : '1000'; ?>"><?php echo h((string) ($item['description'] ?? '')); ?></textarea>
                                    <?php endif; ?>
                                    <label for="image-<?php echo h((string) $item['id']); ?>">Trocar imagem (opcional)</label>
                                    <input id="image-<?php echo h((string) $item['id']); ?>" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp">
                                    <button class="button" type="submit">Salvar alterações</button>
                                </form>
                                <form method="post" onsubmit="return confirm('Remover este item?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="section" value="<?php echo h($sectionKey); ?>">
                                    <input type="hidden" name="id" value="<?php echo h((string) $item['id']); ?>">
                                    <button class="button delete-button" type="submit">Remover</button>
                                </form>
                            </section>
                        <?php endforeach; ?>
                    </div>
                    </details>
                <?php endforeach; ?>

                <details class="admin-manager" id="mensagens">
                    <summary>
                        <span>Mensagens recebidas</span>
                        <span class="admin-manager-count"><?php echo count($store['messages']); ?></span>
                    </summary>
                <?php if (count($store['messages']) === 0): ?>
                    <p class="muted">Ainda não há mensagens recebidas.</p>
                <?php else: ?>
                    <div class="admin-list">
                        <?php foreach (array_reverse($store['messages']) as $receivedMessage): ?>
                            <article class="admin-form">
                                <p><strong>De:</strong> <?php echo h((string) $receivedMessage['name']); ?>
                                    &lt;<a href="mailto:<?php echo h((string) $receivedMessage['email']); ?>"><?php echo h((string) $receivedMessage['email']); ?></a>&gt;</p>
                                <p><strong>Assunto:</strong> <?php echo h((string) $receivedMessage['subject']); ?></p>
                                <p><strong>Recebida:</strong> <?php echo h(date('d/m/Y H:i', strtotime((string) $receivedMessage['received_at']))); ?></p>
                                <p style="white-space:pre-wrap"><?php echo h((string) $receivedMessage['message']); ?></p>
                                <form method="post" onsubmit="return confirm('Remover esta mensagem?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="delete_message">
                                    <input type="hidden" name="id" value="<?php echo h((string) $receivedMessage['id']); ?>">
                                    <button class="button delete-button" type="submit">Remover mensagem</button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </details>
            <?php endif; ?>
        </main>
    <?php else: ?>
        <main>
            <?php if ($page === 'home'): ?>
            <div id="inicio">
            <section class="hero">
                <img id="imagem-destaque" src="<?php echo h($homeHeroImage); ?>" srcset="<?php echo h($homeHeroMobileImage); ?> 840w, <?php echo h($homeHeroImage); ?> 1280w" sizes="100vw" width="1280" height="853" fetchpriority="high" decoding="async" alt="Grupo Vagalumes em apresentação">
                <div class="hero-text">
                    <h1>VAGALUMES</h1>
                    <p>Nós brilhamos em cena</p>
                </div>
            </section>
            <section class="home-section" aria-labelledby="home-events-heading">
                <h2 class="home-section-heading" id="home-events-heading">Próximos eventos</h2>
                <div class="home-cards">
                    <?php foreach (array_slice(array_reverse($store['events']), 0, 3) as $event): ?>
                        <a class="home-card" href="index.php?pagina=agenda">
                            <img src="<?php echo h((string) $event['image']); ?>" loading="lazy" decoding="async" alt="">
                            <span class="home-card-content">
                                <time><?php echo h(displayDate((string) $event['date'])); ?></time>
                                <h3><?php echo h((string) $event['title']); ?></h3>
                                <p><?php echo h((string) $event['location']); ?></p>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a class="home-more" href="index.php?pagina=agenda">Ver agenda</a>
            </section>
            <section class="home-section" aria-labelledby="home-gallery-heading">
                <h2 class="home-section-heading" id="home-gallery-heading">Galeria de fotos</h2>
                <?php $homePhotos = array_slice(array_reverse($store['gallery']), 0, 4); ?>
                <?php if ($homePhotos): ?>
                    <div class="home-gallery-strip">
                        <?php foreach ($homePhotos as $photo): ?>
                            <?php $photoCaption = (string) (($photo['caption'] ?? '') ?: 'Foto dos Vagalumes'); ?>
                            <a class="home-gallery-photo" href="index.php?pagina=galeria" aria-label="Ver galeria: <?php echo h($photoCaption); ?>">
                                <img src="<?php echo h((string) $photo['image']); ?>" loading="lazy" decoding="async" alt="<?php echo h($photoCaption); ?>">
                                <span><?php echo h($photoCaption); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a class="home-more" href="index.php?pagina=galeria">Ver galeria completa</a>
                <?php else: ?>
                    <p class="muted">Em breve, novas fotos do grupo.</p>
                    <a class="home-more" href="index.php?pagina=galeria">Entrar na galeria</a>
                <?php endif; ?>
            </section>
            <section class="home-section" aria-labelledby="home-news-heading">
                <h2 class="home-section-heading" id="home-news-heading">Últimas notícias</h2>
                <div class="home-cards">
                    <?php foreach (array_slice(array_reverse($store['news']), 0, 3) as $newsItem): ?>
                        <a class="home-card" href="index.php?pagina=noticia&amp;id=<?php echo rawurlencode((string) $newsItem['id']); ?>">
                            <img src="<?php echo h((string) $newsItem['image']); ?>" loading="lazy" decoding="async" alt="">
                            <span class="home-card-content">
                                <time><?php echo h(displayDate((string) $newsItem['date'])); ?></time>
                                <h3><?php echo h((string) $newsItem['title']); ?></h3>
                                <p><?php echo h((string) $newsItem['description']); ?></p>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a class="home-more" href="index.php?pagina=noticias">Ver notícias</a>
            </section>
            </div>
            <?php endif; ?>

            <?php if ($page === 'agenda'): ?>
            <div class="agenda-content" id="agenda">
                <section class="agenda-block" aria-labelledby="upcoming-heading">
                    <h1 class="agenda-heading" id="upcoming-heading">Próximos na agenda</h1>
                    <?php if ($upcomingEvents): ?>
                        <div class="agenda-cards">
                            <?php foreach ($upcomingEvents as $event): ?>
                                <a class="agenda-card" href="index.php?pagina=evento&amp;id=<?php echo rawurlencode((string) $event['id']); ?>">
                                    <img src="<?php echo h((string) $event['image']); ?>" alt="">
                                    <span class="agenda-card-copy">
                                        <time><?php echo h(strtoupper(displayDate((string) $event['date']))); ?></time>
                                        <h3><?php echo h((string) $event['title']); ?></h3>
                                        <span class="agenda-location"><?php echo h((string) $event['location']); ?></span>
                                    </span>
                                    <span class="agenda-more">Saiba mais</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="agenda-empty">Em breve, novas datas de apresentações.</p>
                    <?php endif; ?>
                </section>
                <section class="agenda-block" aria-labelledby="past-heading">
                    <h2 class="agenda-heading" id="past-heading">Eventos anteriores</h2>
                    <?php if ($paginatedPastEvents): ?>
                        <div class="agenda-cards">
                            <?php foreach ($paginatedPastEvents as $event): ?>
                                <a class="agenda-card" href="index.php?pagina=evento&amp;id=<?php echo rawurlencode((string) $event['id']); ?>">
                                    <img src="<?php echo h((string) $event['image']); ?>" alt="">
                                    <span class="agenda-card-copy">
                                        <time><?php echo h(strtoupper(displayDate((string) $event['date']))); ?></time>
                                        <h3><?php echo h((string) $event['title']); ?></h3>
                                        <span class="agenda-location"><?php echo h((string) $event['location']); ?></span>
                                    </span>
                                    <span class="agenda-more">Saiba mais</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($agendaPageCount > 1): ?>
                            <nav class="agenda-pagination" aria-label="Paginação dos eventos anteriores">
                                <?php for ($pageNumber = 1; $pageNumber <= $agendaPageCount; $pageNumber++): ?>
                                    <?php if ($pageNumber === $agendaPage): ?>
                                        <span class="current" aria-current="page"><?php echo $pageNumber; ?></span>
                                    <?php else: ?>
                                        <a href="index.php?pagina=agenda&amp;pagina_agenda=<?php echo $pageNumber; ?>"><?php echo $pageNumber; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                <?php if ($agendaPage < $agendaPageCount): ?>
                                    <a href="index.php?pagina=agenda&amp;pagina_agenda=<?php echo $agendaPage + 1; ?>">Próximo »</a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="agenda-empty">Ainda não há eventos anteriores cadastrados.</p>
                    <?php endif; ?>
                </section>
            </div>
            <?php endif; ?>

            <?php if ($page === 'apresentacoes'): ?>
            <section class="section shows-section" id="apresentacoes">
                <h1 class="agenda-heading">Espetáculos</h1>
                <?php if (count($store['presentations']) === 0): ?>
                    <p class="show-empty">Em breve, novos espetáculos dos Vagalumes.</p>
                <?php else: ?>
                    <div class="show-grid">
                        <?php foreach (array_reverse($store['presentations']) as $presentation): ?>
                            <article class="show-card">
                                <img src="<?php echo h((string) $presentation['image']); ?>" alt="<?php echo h((string) $presentation['title']); ?>">
                                <div class="show-card-content">
                                    <h2><?php echo h((string) $presentation['title']); ?></h2>
                                    <a class="button" href="index.php?pagina=espetaculo&amp;id=<?php echo rawurlencode((string) $presentation['id']); ?>">Ver informações da peça</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($page === 'espetaculo'): ?>
                <section class="event-detail show-detail">
                    <?php if ($selectedPresentation !== null): ?>
                        <img src="<?php echo h((string) $selectedPresentation['image']); ?>" alt="<?php echo h((string) $selectedPresentation['title']); ?>">
                        <h1><?php echo h((string) $selectedPresentation['title']); ?></h1>
                        <?php if (!empty($selectedPresentation['date']) || !empty($selectedPresentation['location'])): ?>
                            <dl class="event-info-grid">
                                <?php if (!empty($selectedPresentation['date'])): ?>
                                    <div class="event-info">
                                        <dt>Data</dt>
                                        <dd><?php echo h(displayDate((string) $selectedPresentation['date'])); ?></dd>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($selectedPresentation['location'])): ?>
                                    <div class="event-info">
                                        <dt>Local</dt>
                                        <dd><?php echo h((string) $selectedPresentation['location']); ?></dd>
                                    </div>
                                <?php endif; ?>
                            </dl>
                        <?php endif; ?>
                        <section class="event-description">
                            <?php if (!empty($selectedPresentation['description'])): ?>
                                <p><?php echo nl2br(h((string) $selectedPresentation['description'])); ?></p>
                            <?php else: ?>
                                <p>As informações desta peça serão preenchidas em breve.</p>
                            <?php endif; ?>
                        </section>
                    <?php else: ?>
                        <h1>Espetáculo não encontrado</h1>
                        <p>Este espetáculo não está mais disponível.</p>
                    <?php endif; ?>
                    <a class="button" href="index.php?pagina=apresentacoes">Voltar aos espetáculos</a>
                </section>
            <?php endif; ?>

            <?php if ($page === 'noticias'): ?>
            <section class="news-content" id="noticias">
                <h1 class="agenda-heading">Notícias</h1>
                <?php if ($store['news']): ?>
                    <label class="visually-hidden" for="news-search">Pesquisar notícias</label>
                    <input class="news-search" id="news-search" type="search" placeholder="Pesquisar notícias..." autocomplete="off">
                    <div class="news-list">
                        <?php foreach (array_reverse($store['news']) as $newsItem): ?>
                            <article class="news-row">
                                <img src="<?php echo h((string) $newsItem['image']); ?>" alt="<?php echo h((string) $newsItem['title']); ?>">
                                <div class="news-row-content">
                                    <time><?php echo h(displayDate((string) $newsItem['date'])); ?></time>
                                    <h2><?php echo h((string) $newsItem['title']); ?></h2>
                                    <p><?php echo h((string) $newsItem['description']); ?></p>
                                    <a class="button" href="index.php?pagina=noticia&amp;id=<?php echo rawurlencode((string) $newsItem['id']); ?>">Ler notícia</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <p class="news-empty" id="news-no-results" role="status" hidden>Nenhuma notícia encontrada.</p>
                    <p class="visually-hidden" id="news-search-status" aria-live="polite"></p>
                <?php else: ?>
                    <p class="news-empty">Ainda não há notícias publicadas.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($page === 'noticias'): ?>
            <script>
                const newsSearch = document.querySelector('#news-search');
                const newsRows = Array.from(document.querySelectorAll('.news-row'));
                const noNewsResults = document.querySelector('#news-no-results');
                const newsSearchStatus = document.querySelector('#news-search-status');
                if (newsSearch && noNewsResults && newsSearchStatus) {
                    const normalizeNewsText = (text) => text
                        .toLocaleLowerCase('pt-BR')
                        .normalize('NFD')
                        .replace(/[\u0300-\u036f]/g, '');

                    newsSearch.addEventListener('input', () => {
                        const query = normalizeNewsText(newsSearch.value.trim());
                        let visibleCount = 0;
                        newsRows.forEach((row) => {
                            const matches = normalizeNewsText(row.textContent || '').includes(query);
                            row.hidden = !matches;
                            if (matches) visibleCount++;
                        });
                        noNewsResults.hidden = visibleCount > 0;
                        newsSearchStatus.textContent = query === ''
                            ? ''
                            : `${visibleCount} ${visibleCount === 1 ? 'notícia encontrada' : 'notícias encontradas'}.`;
                    });
                }
            </script>
            <?php endif; ?>
            <?php if ($page === 'galeria'): ?>
            <section class="section" id="galeria">
                <h2>Galeria de fotos</h2>
                <div class="cards gallery">
                    <?php foreach (array_reverse($store['gallery']) as $photo): ?>
                        <figure class="card">
                            <button class="gallery-photo" type="button" data-image="<?php echo h((string) $photo['image']); ?>" data-caption="<?php echo h((string) ($photo['caption'] ?: 'Foto dos Vagalumes')); ?>" aria-label="Ampliar imagem: <?php echo h((string) ($photo['caption'] ?: 'Foto dos Vagalumes')); ?>">
                                <img src="<?php echo h((string) $photo['image']); ?>" alt="<?php echo h((string) ($photo['caption'] ?: 'Foto dos Vagalumes')); ?>">
                            </button>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($page === 'galeria'): ?>
                <dialog class="image-viewer" aria-label="Imagem ampliada">
                    <button class="image-viewer-close" type="button" aria-label="Fechar imagem">&times;</button>
                    <img src="" alt="">
                    <p class="viewer-caption"></p>
                </dialog>
            <?php endif; ?>

            <?php if ($page === 'historia'): ?>
                <section class="history-page">
                    <header class="history-page-heading">
                        <img src="img/logo-optimized.png" width="180" height="180" alt="Logo Vagalumes" decoding="async">
                        <h1>O grupo Vagalume de teatro</h1>
                    </header>
                    <img class="history-feature-photo" src="<?php echo h($defaultImage); ?>" alt="Vagalumes em apresentação teatral">
                    <article class="history-article">
                        <section class="text-panel">
                            <h2>Uma história em construção</h2>
                            <p>Este espaço é uma apresentação de exemplo para a história do grupo. Entre ensaios, encontros e apresentações, cada momento ajuda a construir uma trajetória cheia de arte e imaginação.</p>
                            <p>Blá, blá, blá... aqui poderá entrar a história real dos Vagalumes: como o grupo começou, quem participou e quais lembranças marcaram o caminho.</p>
                        </section>
                        <section class="text-panel">
                            <h2>Brilho que continua</h2>
                            <p>O palco aproxima pessoas e transforma ideias em histórias. Este texto é provisório e pode ser trocado depois por informações reais, datas, lembranças e curiosidades do grupo.</p>
                        </section>
                    </article>
                </section>
            <?php endif; ?>

            <?php if ($page === 'participacoes'): ?>
                <section class="content-participations">
                    <h1>Participações dos Vagalumes</h1>
                    <div class="participation-list">
                        <?php for ($participationNumber = 1; $participationNumber <= 12; $participationNumber++): ?>
                            <article class="participation-item">
                                <h2>2??? — tan tan</h2>
                                <p>Blá, blá, blá... texto de exemplo para esta participação. Este conteúdo pode ser substituído depois pelos detalhes verdadeiros.</p>
                            </article>
                        <?php endfor; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($page === 'contato'): ?>
                <section class="content-contact">
                    <section class="contact-card">
                        <h1>Contato</h1>
                        <div class="contact-layout">
                            <img class="contact-photo" src="<?php echo h($defaultImage); ?>" alt="Vagalumes em apresentação teatral">
                            <div>
                                <img class="contact-logo" src="img/logo-optimized.png" width="180" height="180" alt="Logo Vagalumes" decoding="async">
                                <p class="contact-intro">Tem uma dúvida ou quer falar com o grupo? Envie sua mensagem.</p>
                                <?php if ($message !== ''): ?>
                                    <p class="notice" role="status"><?php echo h($message); ?></p>
                                <?php endif; ?>
                                <form class="form-contact" action="index.php?pagina=contato" method="post">
                                    <input type="hidden" name="csrf_token" value="<?php echo h((string) $_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="send_contact_message">
                                    <label for="contact-name">Nome<input id="contact-name" name="name" type="text" maxlength="120" autocomplete="name" required></label>
                                    <label for="contact-email">E-mail<input id="contact-email" name="email" type="email" maxlength="254" autocomplete="email" required></label>
                                    <label for="contact-subject">Assunto<input id="contact-subject" name="subject" type="text" maxlength="160" required></label>
                                    <label for="contact-message">Mensagem<textarea id="contact-message" name="message" maxlength="5000" required></textarea></label>
                                    <button type="submit">Enviar mensagem <span aria-hidden="true">→</span></button>
                                </form>
                            </div>
                        </div>
                    </section>
                </section>
            <?php endif; ?>

            <?php if ($page === 'noticia'): ?>
                <section class="content-reading">
                    <?php if ($selectedNews !== null): ?>
                        <time><?php echo h(displayDate((string) $selectedNews['date'])); ?></time>
                        <h1><?php echo h((string) $selectedNews['title']); ?></h1>
                        <img src="<?php echo h((string) $selectedNews['image']); ?>" alt="<?php echo h((string) $selectedNews['title']); ?>">
                        <section class="text-panel"><p><?php echo h((string) $selectedNews['description']); ?></p></section>
                    <?php else: ?>
                        <h1>Nenhuma notícia disponível</h1>
                    <?php endif; ?>
                    <a class="button" href="index.php?pagina=noticias">Voltar para notícias</a>
                </section>
            <?php endif; ?>

            <?php if ($page === 'evento'): ?>
                <section class="event-detail">
                    <?php if ($selectedEvent !== null): ?>
                        <img src="<?php echo h((string) $selectedEvent['image']); ?>" alt="<?php echo h((string) $selectedEvent['title']); ?>">
                        <time class="event-meta"><?php echo h(displayDate((string) $selectedEvent['date'])); ?></time>
                        <h1><?php echo h((string) $selectedEvent['title']); ?></h1>
                        <dl class="event-info-grid">
                            <div class="event-info">
                                <dt>Data</dt>
                                <dd><?php echo h(displayDate((string) $selectedEvent['date'])); ?></dd>
                            </div>
                            <div class="event-info">
                                <dt>Local</dt>
                                <dd><?php echo h((string) $selectedEvent['location']); ?></dd>
                            </div>
                            <?php if (!empty($selectedEvent['price'])): ?>
                                <div class="event-info">
                                    <dt>Preço</dt>
                                    <dd><?php echo h((string) $selectedEvent['price']); ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($selectedEvent['classification'])): ?>
                                <div class="event-info">
                                    <dt>Classificação indicativa</dt>
                                    <dd><?php echo h((string) $selectedEvent['classification']); ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($selectedEvent['actors'])): ?>
                                <div class="event-info">
                                    <dt>Atores</dt>
                                    <dd><?php echo h((string) $selectedEvent['actors']); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                        <?php if (!empty($selectedEvent['description'])): ?>
                            <section class="event-description">
                                <p><?php echo nl2br(h((string) $selectedEvent['description'])); ?></p>
                            </section>
                        <?php endif; ?>
                        <?php if (!empty($selectedEvent['ticket_url'])): ?>
                            <a class="button event-ticket-button" href="<?php echo h((string) $selectedEvent['ticket_url']); ?>" target="_blank" rel="noopener noreferrer">Participar</a>
                        <?php endif; ?>
                    <?php else: ?>
                        <h1>Evento não encontrado</h1>
                        <p>Este evento não está mais disponível.</p>
                    <?php endif; ?>
                    <a class="button" href="index.php?pagina=agenda">Voltar para a agenda</a>
                </section>
            <?php endif; ?>

            <?php if ($page === 'skoliosys'): ?>
                <div class="skoliosys-content">
                    <section class="skoliosys-hero" id="sk-inicio">
                        <div><h1>SKOLIOSYS</h1><p>ROCK • SOM • CAOS</p><a class="button" href="#sk-musicas">Ouvir músicas</a></div>
                    </section>
                    <section class="sk-section" id="sk-sobre">
                        <h2 class="sk-title">A <span>Banda</span></h2>
                        <p>Skoliosys é uma banda de rock que transforma energia, distorção e atitude em música.</p>
                        <p>Criada para fazer barulho e ocupar seu próprio espaço na cena, a banda mistura riffs pesados, melodias marcantes e letras que carregam intensidade.</p>
                        <p>Este é apenas o começo.</p>
                    </section>
                    <section class="sk-section" id="sk-musicas">
                        <h2 class="sk-title"><span>Músicas</span></h2>
                        <div class="sk-grid">
                            <?php foreach (['01 — Ruído', '02 — Sem Controle', '03 — Queda', '04 — Último Sinal'] as $song): ?>
                                <article class="sk-song"><strong><?php echo h($song); ?></strong><button class="play" type="button" onclick="playMusic(this)">▶</button></article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <section class="sk-section" id="sk-banda">
                        <h2 class="sk-title"><span>Integrantes</span></h2>
                        <div class="sk-grid">
                            <?php foreach ([['Vocal', '🎤'], ['Guitarra', '🎸'], ['Baixo', '🎸'], ['Bateria', '🥁']] as [$role, $icon]): ?>
                                <article class="sk-card"><h2><?php echo h($icon); ?> Nome</h2><p><?php echo h($role); ?></p></article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <section class="sk-section" id="sk-shows">
                        <h2 class="sk-title">Próximos <span>Shows</span></h2>
                        <div class="sk-show"><strong class="sk-date">12 OUT 2026</strong><span>Festival de Rock — Campo Verde</span></div>
                        <div class="sk-show"><strong class="sk-date">24 OUT 2026</strong><span>Rock Night — Cuiabá</span></div>
                        <div class="sk-show"><strong class="sk-date">07 NOV 2026</strong><span>Underground Festival</span></div>
                    </section>
                    <section class="sk-section" id="sk-contato">
                        <h2 class="sk-title">Fale com a <span>Skoliosys</span></h2>
                        <p style="text-align:center">Shows, eventos, parcerias e contatos.</p>
                        <div style="text-align:center">
                            <a class="sk-social" href="#">Instagram</a>
                            <a class="sk-social" href="#">YouTube</a>
                            <a class="sk-social" href="#">Spotify</a>
                            <a class="sk-social" href="mailto:contato@skoliosys.com">E-mail</a>
                        </div>
                    </section>
                </div>
            <?php endif; ?>
        </main>
        <footer>
            <p class="footer-social-heading">Acompanhe nossas redes</p>
            <a class="footer-instagram" href="https://www.instagram.com/grupovagalume_de_teatro/" target="_blank" rel="noopener noreferrer" aria-label="Visite o Instagram do grupo Vagalumes">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2Zm0 2A3.5 3.5 0 0 0 4 7.5v9A3.5 3.5 0 0 0 7.5 20h9a3.5 3.5 0 0 0 3.5-3.5v-9A3.5 3.5 0 0 0 16.5 4h-9ZM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10Zm0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6Zm5.25-3.25a1.25 1.25 0 1 1 0 2.5 1.25 1.25 0 0 1 0-2.5Z"/>
                </svg>
            </a>
            <a class="footer-handle" href="https://www.instagram.com/grupovagalume_de_teatro/" target="_blank" rel="noopener noreferrer">@Vagalume</a>
            <div class="footer-credit">
                <span>Realização Celeiro das Artes</span>
                <img src="https://instagram.froo2-1.fna.fbcdn.net/v/t51.2885-19/469490364_477440901550408_4125881730796231433_n.jpg?_nc_cat=104&amp;_nc_map=urlgen_bucketless&amp;ig_cache_key=GLza_xtIkVbfOrIBAAkbYgWTE0I5bkULAAAB0j-ccb7-5&amp;ccb=7-5&amp;_nc_sid=669407&amp;efg=eyJ2ZW5jb2RlX3RhZyI6InByb2ZpbGVfcGljLnd3dy44ODYuQzMifQ%3D%3D&amp;_nc_ohc=6LV1sj_hL_MQ7kNvwHnMUmT&amp;_nc_oc=AdpADlTJ39-3t9D3DF6uNGN4CczMpTqg0CIdZq4UCdtoFjTngFHP-L2P_VCu2o1zuDI&amp;_nc_zt=24&amp;_nc_ht=instagram.froo2-1.fna&amp;_nc_ss=7b6a8&amp;oh=00_AQRNItN1nOAQXYcB7n3P81nRhDUBCDgdLxYVZNDmqzkO-w&amp;oe=6AFB2D9E" alt="Logo Celeiro das Artes" loading="lazy">
            </div>
        </footer>
        <?php if ($page === 'home'): ?>
        <script>
            const imagensDestaque = [
                'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.37_6df1b1f4.jpg',
                'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.44_562ce0ac.jpg',
                'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.49_4a91fa51.jpg',
                'img/img2/Imagem do WhatsApp de 2025-01-13 à(s) 14.28.56_4ab1b440.jpg'
            ];
            const imagemDestaque = document.querySelector('#imagem-destaque');
            let indiceImagem = 0;
            window.setInterval(() => {
                indiceImagem = (indiceImagem + 1) % imagensDestaque.length;
                imagemDestaque.src = imagensDestaque[indiceImagem];
            }, 7000);
        </script>
        <?php endif; ?>
        <?php if ($page === 'galeria'): ?>
        <script>
            const imageViewer = document.querySelector('.image-viewer');
            const viewerImage = imageViewer.querySelector('img');
            const viewerCaption = imageViewer.querySelector('.viewer-caption');

            document.querySelectorAll('.gallery-photo').forEach((photoButton) => {
                photoButton.addEventListener('click', () => {
                    viewerImage.src = photoButton.dataset.image;
                    viewerImage.alt = photoButton.dataset.caption;
                    viewerCaption.textContent = photoButton.dataset.caption;
                    imageViewer.showModal();
                });
            });

            imageViewer.querySelector('.image-viewer-close').addEventListener('click', () => imageViewer.close());
            imageViewer.addEventListener('click', (event) => {
                if (event.target === imageViewer) {
                    imageViewer.close();
                }
            });
        </script>
        <?php endif; ?>
    <?php endif; ?>
    <script>
        if (document.body.classList.contains('site-loading')) {
            const loadingScreen = document.querySelector('.loading-screen');
            const minimumLoadingTime = 2000;
            const loadingStartedAt = performance.now();
            const localImagePromises = Array.from(document.images)
                .filter((image) => image.loading !== 'lazy' && !/^https?:\/\//i.test(image.currentSrc || image.src))
                .map((image) => {
                    if (image.complete) return Promise.resolve();
                    return new Promise((resolve) => {
                        image.addEventListener('load', resolve, { once: true });
                        image.addEventListener('error', resolve, { once: true });
                    });
                });

            Promise.all(localImagePromises).then(() => {
                const elapsed = performance.now() - loadingStartedAt;
                window.setTimeout(() => {
                    loadingScreen.classList.add('is-hidden');
                    document.body.classList.remove('site-loading');
                }, Math.max(0, minimumLoadingTime - elapsed));
            });
        }

        const cabecalho = document.querySelector('.cabecalho');
        if (document.body.classList.contains('home-page')) {
            window.addEventListener('scroll', () => {
                document.body.classList.toggle('home-scrolled', window.scrollY > 40);
            });
        } else if (cabecalho) {
            window.addEventListener('scroll', () => {
                cabecalho.classList.toggle('reduzido', window.scrollY > 40);
            });
        }
    </script>
</body>
</html>
