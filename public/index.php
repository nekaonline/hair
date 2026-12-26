<?php
require dirname(__DIR__) . '/src/bootstrap.php';

$requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$route = str_ends_with($requestPath, '/sitemap.xml') ? 'sitemap' : (str_ends_with($requestPath, '/robots.txt') ? 'robots' : (string) ($_GET['r'] ?? 'home'));
if (!Database::isInstalled()) {
    redirect(base_path() . '/install.php');
}

$controller = new PublicController();
try {
    switch ($route) {
        case 'home': $controller->home(); break;
        case 'booking': $controller->booking(); break;
        case 'slots': $controller->slots(); break;
        case 'pay': $controller->pay(); break;
        case 'mock-pay': $controller->mockPay(); break;
        case 'payment/callback': $controller->paymentCallback(); break;
        case 'receipt': $controller->receipt(); break;
        case 'track': $controller->track(); break;
        case 'blog': $controller->blog(); break;
        case 'article': $controller->article(); break;
        case 'portfolio': $controller->portfolio(); break;
        case 'contact': $controller->contact(); break;
        case 'sitemap': $controller->sitemap(); break;
        case 'robots': $controller->robots(); break;
        default: $controller->notFound();
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    $controller->pageForError($e->getMessage());
}
