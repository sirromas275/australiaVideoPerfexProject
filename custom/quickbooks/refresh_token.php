<?

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/auth/Auth.php';

use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2LoginHelper;


try {
    $table = Auth::LIVE_CONFIG_TABLE;
    Auth::setCurrentConfigTable($table);
    $config = Auth::getApiCredentials($table,true);


    echo "<br>Config data<pre>";
    print_r($config);
    echo "</pre><br>";
    

    $oauth2LoginHelper = new OAuth2LoginHelper($config['ClientID'], $config['ClientSecret']);
    $accessTokenObj = $oauth2LoginHelper->refreshAccessTokenWithRefreshToken($config['refreshTokenKey']);
    $accessTokenValue = $accessTokenObj->getAccessToken();
    $refreshTokenValue = $accessTokenObj->getRefreshToken();
    echo "Access Token is: $accessTokenValue <br><br>";
    echo "RefreshToken Token is: $refreshTokenValue <br><br>";
    Auth::saveAccessRefreshTokens($table, $accessTokenValue, $refreshTokenValue);
    echo "New access and refresh tokens are saved in DB ... ";
} catch (Exception $e) {
    echo 'Caught exception: ', $e->getMessage(), "\n";
}




