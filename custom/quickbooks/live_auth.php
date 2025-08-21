<?

require_once __DIR__ . '/auth/Auth.php';

use QuickBooksOnline\API\DataService\DataService;

try {
    $table = Auth::LIVE_CONFIG_TABLE;
    Auth::setCurrentConfigTable($table);
    $config = Auth::getApiCredentials($table);
    $dataService = DataService::Configure($config);
    $OAuth2LoginHelper = $dataService->getOAuth2LoginHelper();
    $authorizationCodeUrl = $OAuth2LoginHelper->getAuthorizationCodeURL();
    header("Location: $authorizationCodeUrl");
} catch (Exception $e) {
    echo 'Caught exception: ', $e->getMessage(), "\n";
}


