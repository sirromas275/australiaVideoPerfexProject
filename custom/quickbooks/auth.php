<?php

require_once __DIR__ . '/../quickbooks/auth/Auth.php';

use QuickBooksOnline\API\DataService\DataService;

if ($_REQUEST) {
    Auth::writeLog($_REQUEST);
    $code = $_REQUEST['code'];
    $state = $_REQUEST['state'];
    $realmId = $_REQUEST['realmId'];
    try {
        $table = Auth::getCurrentConfigTable();
        $config = Auth::getApiCredentials($table);
        $dataService = DataService::Configure($config);
        $OAuth2LoginHelper = $dataService->getOAuth2LoginHelper();
        $accessTokenObj = $OAuth2LoginHelper->exchangeAuthorizationCodeForToken($code, $realmId);
        $accessTokenValue = $accessTokenObj->getAccessToken();
        $refreshTokenValue = $accessTokenObj->getRefreshToken();
        Auth::setAccessToken($table, $accessTokenValue, $refreshTokenValue, $state, $realmId);

        echo "New token has been set<pre>";
        print_r($_REQUEST);
        echo "</pre>";

        //$homeUrl = Auth::REDIRECT_URL;
        //header("Location: $homeUrl");
    } catch (Exception $e) {
        echo 'Caught exception: ', $e->getMessage(), "\n";
    }
}


