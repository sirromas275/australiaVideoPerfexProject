<?php

require_once __DIR__ . '/../auth/Auth.php';

/**
 * Class Webhooks
 */
class Webhooks
{

    /**
     *  Path to webhook log file
     */
    const WEBHOOK_LOG_PATH = __DIR__ . '/../webhook.log';

    /**
     * @var Database
     */
    public $db;

    /**
     * Webhooks constructor.
     */
    public function __construct()
    {
        $this->db = new Database();
    }


    /**
     * @param $response
     */
    public static function writeLog($response)
    {
        $data = print_r($response, true);
        file_put_contents(self::WEBHOOK_LOG_PATH, $data . PHP_EOL, FILE_APPEND);
    }


}