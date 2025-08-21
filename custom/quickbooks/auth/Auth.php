<?php

require_once __DIR__ . '/../database/Database.php';
require_once __DIR__ . '/../../../vendor/autoload.php';

use QuickBooksOnline\API\Core\ServiceContext;
use QuickBooksOnline\API\DataService\DataService;
use QuickBooksOnline\API\PlatformService\PlatformService;
use QuickBooksOnline\API\Core\Http\Serialization\XmlObjectSerializer;

/**
 * Class Auth
 */
class Auth
{
    /**
     * @var Database instance
     */
    public static $db;

    /**
     *   Path to log file with auth requests
     */
    const AUTH_LOG_PATH = __DIR__ . '/../auth.log';

    /**
     *  Path to log file with API requests
     */
    const QUERY_LOG_PATH = __DIR__ . '/../query.log';

    /**
     *   Sandboxed mode config table
     */
    const SANDBOX_CONFIG_TABLE = 'qb_sandbox_credentials';

    /**
     *   Live mode config table
     */
    const LIVE_CONFIG_TABLE = 'qb_live_credentials';

    /**
     *   Url to redirect after token update
     */
    const REDIRECT_URL = 'https://thinkvideoproduction.com.au/portal/admin/';

    /**
     * @param $response
     */
    public static function writeLog($response)
    {
        $data = print_r($response, true);
        file_put_contents(self::AUTH_LOG_PATH, $data . PHP_EOL, FILE_APPEND);
    }


    /**
     * @param $table
     * @param bool $call
     * @return array
     */
    public static function getApiCredentials($table, $call = false)
    {
        $db = new Database();
        $query = "select * from $table";
        $result = $db->query($query);
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            if ($call) {
                $config = [
                    'auth_mode' => $row['auth_mode'],
                    'ClientID' => $row['client_id'],
                    'ClientSecret' => $row['client_secret'],
                    'accessTokenKey' => $row['access_token'],
                    'refreshTokenKey' => $row['refresh_token'],
                    'QBORealmID' => $row['realm_id'],
                    'baseUrl' => $row['base_url']
                ];
            } else {
                $config = [
                    'auth_mode' => $row['auth_mode'],
                    'ClientID' => $row['client_id'],
                    'ClientSecret' => $row['client_secret'],
                    'RedirectURI' => $row['redirect_uri'],
                    'scope' => $row['scope'],
                    'baseUrl' => $row['base_url']
                ];
            }
        }
        return $config;
    }

    /**
     * @param $table
     * @param $accessToken
     * @param $refreshToken
     */
    public static function saveAccessRefreshTokens($table, $accessToken, $refreshToken)
    {
        $db = new Database();
        $query = "update $table set access_token='$accessToken',  refresh_token='$refreshToken'";
        //echo "Query: $query <br>";
        $db->query($query);
    }

    /**
     * @param $mode
     * @return DataService
     */
    public static function getDataService($mode)
    {
        $table = ($mode == 'sandbox') ? self::SANDBOX_CONFIG_TABLE : self::LIVE_CONFIG_TABLE;
        $config = self::getApiCredentials($table, true);
        try {
            $dataService = DataService::Configure($config);
            $OAuth2LoginHelper = $dataService->getOAuth2LoginHelper();
            $accessToken = $OAuth2LoginHelper->refreshToken();
            $dataService->updateOAuth2Token($accessToken);
            $dataService->throwExceptionOnError(true);
            $dataService->setLogLocation(self::QUERY_LOG_PATH);
            return $dataService;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @param $table
     */
    public static function setCurrentConfigTable($table)
    {
        $db = new Database();
        $query = "update current_config_table set current_table='$table' where id=1";
        $db->query($query);
    }

    /**
     * Generate md5 hash
     * @return string
     */
    function appGenerateHash()
    {
        return md5(rand() . microtime() . time() . uniqid());
    }

    /**
     * @return string
     */
    public static function getCurrentConfigTable()
    {
        $db = new Database();
        $query = "select * from current_config_table where id=1";
        $result = $db->query($query);
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            $table = $row['current_table'];
        }
        return $table;
    }


    /**
     * @param $table
     * @param $accessTokenValue
     * @param $refreshTokenValue
     * @param $state
     * @param $realmId
     */
    public static function setAccessToken($table, $accessTokenValue, $refreshTokenValue, $state, $realmId)
    {
        $db = new Database();
        $query = "update $table 
                    set access_token='$accessTokenValue', 
                        refresh_token='$refreshTokenValue',
                        realm_id='$realmId',
                        state='$state'";
        $db->query($query);
    }


}