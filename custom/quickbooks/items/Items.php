<?php

require_once __DIR__ . '/../auth/Auth.php';

/**
 * Class Items
 */
class Items
{
    /**
     *   Path to log file
     */
    const ITEMS_LOG_PATH = __DIR__ . '/../items.log';

    /**
     * @var Database
     */
    public $db;

    /**
     * @var \QuickBooksOnline\API\DataService\DataService
     */
    public $service;


    /**
     * Items constructor.
     */
    public function __construct()
    {
        $mode = 'live';
        $this->db = new Database();
        $this->service = Auth::getDataService($mode);
    }

    /**
     * @param $response
     */
    public function writeLog($response)
    {
        $data = print_r($response, true);
        file_put_contents(self::ITEMS_LOG_PATH, $data . PHP_EOL, FILE_APPEND);
    }

    /**
     * @return array
     */
    public function getQBItems()
    {
        try {
            $items = $this->service->FindAll('Item', 0, 1000);
            return $items;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @param $item
     * @return int
     */
    public function isItemExists($item)
    {
        $data = [
            $item->Description,
            $item->FullyQualifiedName,
            $item->UnitPrice
        ];
        $query = "select * from tblitems where description=? and long_description=? and rate=?";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $rows = $stmt->fetchAll(PDO::FETCH_CLASS);
        return count($rows);
    }

    /**
     *
     */
    public function pullItems()
    {
        $items = $this->getQBItems();
        if (is_array($items) and count($items) > 0) {
            $i = 0;
            foreach ($items as $item) {
                $exists = $this->isItemExists($item);
                $this->writeLog("Item with ID: $item->Id exists $exists");
                echo "Item with ID: $item->Id exists $exists <br>";
                if ($exists == 0) {
                    $this->createItem($item);
                    $i++;
                }
            }
            $this->writeLog("Total items added: $i");
            echo "Total items added: $i <br>";
        }
    }

    /**
     * @param $item
     */
    public function createItem($item)
    {
        $data = [
            $item->Description,
            $item->FullyQualifiedName,
            $item->UnitPrice,
            1,
            "",
            $item->Id
        ];
        $query = "insert into tblitems 
                    (description,
                     long_description,	
                     rate, 
                     tax, 
                     unit,
                     quickbooks_id) values (?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
    }
}