<?php

$menuService = new MenuService($_SESSION['user_id']);
$searchItems = $menuService->getSearchItems();

$assetRef = BASE_PATH . '/public/js/app.js';
$cssTokens = BASE_PATH . '/public/css/tokens.css';
$cssApp = BASE_PATH . '/public/css/app.css';
$jsCrud = BASE_PATH . '/public/js/crud.js';
$dtDir = BASE_PATH . '/public/vendor/datatables';
$jqueryPath = BASE_PATH . '/public/vendor/jquery/jquery.min.js';
$cssDtSavid = BASE_PATH . '/public/css/datatables-savid.css';
$jsDtSavid = BASE_PATH . '/public/js/datatables-savid.js';
$jsCsrf = BASE_PATH . '/public/js/csrf.js';
$jsFetchSafe = BASE_PATH . '/public/js/fetch-safe.js';
$assetsV = max(
    is_readable($assetRef) ? (int)filemtime($assetRef) : time(),
    is_readable($cssTokens) ? (int)filemtime($cssTokens) : 0,
    is_readable($cssApp) ? (int)filemtime($cssApp) : 0,
    is_readable($cssDtSavid) ? (int)filemtime($cssDtSavid) : 0,
    is_readable($jsCrud) ? (int)filemtime($jsCrud) : 0,
    is_readable($jsDtSavid) ? (int)filemtime($jsDtSavid) : 0,
    is_readable($jsCsrf) ? (int)filemtime($jsCsrf) : 0,
    is_readable($jsFetchSafe) ? (int)filemtime($jsFetchSafe) : 0,
    is_readable($dtDir . '/datatables.min.js') ? (int)filemtime($dtDir . '/datatables.min.js') : 0,
    is_readable($dtDir . '/buttons.colVis.min.js') ? (int)filemtime($dtDir . '/buttons.colVis.min.js') : 0,
    is_readable($jqueryPath) ? (int)filemtime($jqueryPath) : 0,
    (int)($_SESSION['asset_cache_bust'] ?? 0),
    1
);

?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SAVID</title>

<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png?v=<?= (int)$assetsV ?>">
<link rel="icon" type="image/png" sizes="192x192" href="/favicon-192.png?v=<?= (int)$assetsV ?>">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=<?= (int)$assetsV ?>">

<link rel="stylesheet" href="/css/tokens.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/css/app.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/vendor/datatables/datatables.min.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/vendor/datatables/buttons.dataTables.min.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/vendor/datatables/colReorder.dataTables.min.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/vendor/datatables/fixedHeader.dataTables.min.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/vendor/datatables/responsive.dataTables.min.css?v=<?= (int)$assetsV ?>">
<link rel="stylesheet" href="/css/datatables-savid.css?v=<?= (int)$assetsV ?>">

</head>

<?php
$sessionIdleMin = isset($_SESSION['sesion_idle_minutos']) ? (int)$_SESSION['sesion_idle_minutos'] : 0;
if ($sessionIdleMin < 0) {
    $sessionIdleMin = 0;
}
?>

<body class="dark-mode" data-session-idle-minutes="<?= (int)$sessionIdleMin ?>">

<div class="app-container">

<!-- SIDEBAR -->

<div class="sidebar-floating">

<div class="user-header">
<span class="arrow">▶</span>
<span class="username"><?php echo $_SESSION['nombre']; ?></span>
</div>

<div class="user-body hidden" id="userBody">

<?php $fotoUsuario = trim((string)($_SESSION['foto_ruta'] ?? '')); ?>
<img src="<?= $fotoUsuario !== '' ? htmlspecialchars($fotoUsuario, ENT_QUOTES, 'UTF-8') : '/img/avatar.png' ?>" class="avatar-sidebar" alt="Foto de perfil">

<p class="empresa">
<?php echo $_SESSION['empresa'] ?? 'Sin empresa'; ?>
</p>

<p class="sede">
<?php echo $_SESSION['sede'] ?? 'Sin sede'; ?>
</p>

<div class="sidebar-actions">

<a href="#" id="btnCambiarSede" title="Cambiar empresa / sede">🔄</a>

<a href="?url=dashboard/refreshAssets" title="Actualizar JS y CSS (evitar caché antigua)">🧹</a>

<a href="?url=cuenta/cambiarPassword" title="Cambiar mi contraseña">🔑</a>

<a href="?url=login/logout" title="Cerrar sesión">🚪</a>

<button id="toggleTheme" class="theme-icon">
☀️
</button>

</div>

</div>

</div>

<!-- CONTENIDO -->

<div class="main-content">

<header class="topbar">

<div class="breadcrumb">
<?= $breadcrumb ?? '' ?>
</div>

<button type="button" id="btnOpenSearch" class="topbar-search-btn" title="Buscar en el sistema (Ctrl+K)" aria-label="Buscar en el sistema">
🔍 <span class="topbar-search-btn-hint">Ctrl+K</span>
</button>

</header>

<main class="content">
<?php if (!empty($_SESSION['flash_notice'])): ?>
<div class="error-message" style="margin-bottom:16px;">
<?= htmlspecialchars((string)$_SESSION['flash_notice'], ENT_QUOTES, 'UTF-8') ?>
</div>
<?php unset($_SESSION['flash_notice']); endif; ?>
<?php require $view; ?>
</main>

</div>

</div>

<!-- BUSCADOR -->

<div id="searchOverlay" class="search-overlay" aria-hidden="true">

<input
type="text"
id="searchInput"
placeholder="Buscar en el sistema..."
autocomplete="off"
>

<div id="searchResults"></div>

</div>

<!-- MODAL CONTEXTO -->
<div id="contextModal" class="modal hidden">
<div class="modal-content">
<div class="modal-header-bar">
<span class="close-modal" id="closeContextModal" role="button" tabindex="0" aria-label="Cerrar">&times;</span>
</div>
<div id="contextContainer"></div>
</div>
</div>

<script nonce="<?= CspNonceService::value() ?>">
<?php
$promptContextModal = isset($_SESSION['user_id'])
    && !ContextGateService::hasOperationalContext();
?>
document.addEventListener("DOMContentLoaded", function(){

    <?php if ($promptContextModal): ?>
    setTimeout(function () {
        document.getElementById("btnCambiarSede")?.click();
    }, 300);
    <?php endif; ?>

});
</script>

<script nonce="<?= CspNonceService::value() ?>">
window.CSRF_TOKEN = "<?= CsrfService::token() ?>";
// Nonce de ESTA página (no el de la respuesta fetch()eada): ejecutarScripts()
// en app.js lo necesita para los scripts de contenido AJAX inyectado por
// innerHTML — su propio atributo nonce es el de OTRA petición PHP y nunca
// coincide con la CSP del documento donde en verdad se ejecutan.
window.CSP_NONCE = "<?= CspNonceService::value() ?>";
</script>

<script nonce="<?= CspNonceService::value() ?>">

const systemRoutes = [

<?php foreach ($searchItems as $item): ?>

{
name:"<?php echo strtoupper($item['nombre']); ?>",
url:"?url=<?php echo $item['ruta']; ?>"
},

<?php endforeach; ?>

];

</script>

<script src="/js/csrf.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/fetch-safe.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/app.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/theme.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/search.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/jquery/jquery.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/datatables.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/jszip.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/buttons.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/buttons.html5.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/buttons.print.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/buttons.colVis.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/colReorder.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/fixedHeader.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/vendor/datatables/responsive.min.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/datatables-savid.js?v=<?= (int)$assetsV ?>"></script>
<script src="/js/crud.js?v=<?= (int)$assetsV ?>"></script>
<?php
if (!empty($_SESSION['sesion_idle_minutos']) && (int)$_SESSION['sesion_idle_minutos'] > 0) {
    $sidPath = BASE_PATH . '/public/js/session_idle.js';
    $sidV = is_readable($sidPath) ? (int)filemtime($sidPath) : (int)$assetsV;
    echo '<script src="/js/session_idle.js?v=' . (int)$sidV . '"></script>';
}
if (!empty($_SESSION['user_id'])) {
    $spPath = BASE_PATH . '/public/js/sesiones_ping.js';
    $spV = is_readable($spPath) ? (int)filemtime($spPath) : (int)$assetsV;
    echo '<script src="/js/sesiones_ping.js?v=' . (int)$spV . '"></script>';
}
?>

</body>
</html>