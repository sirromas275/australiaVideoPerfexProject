<?php


/**
 * Description of class
 *
 * @author sirromas
 */
class Database
{
    /**
     *     CRM Database
     */
    const DATABASE = 'thinkvpc_portal';

    /**
     *  CRM host
     */
    const HOST = 'localhost';

    /**
     *  CRM Database user
     */
    const USER = 'thinkvpc_portal-user';

    /**
     *  CRM Database password
     */
    const PWD = 'Lbd!@6v30NlJ';


    /**
     * Database constructor.
     */
    function __construct()
    {
        $databaseName = self::DATABASE;
        $host = self::HOST;
        $user = self::USER;
        $password = self::PWD;

        $dsn = "mysql:dbname=$databaseName;host=$host";
        try {
            $db = new PDO($dsn, $user, $password);
            $this->db = $db;
        } catch (PDOException $e) {
            echo 'Connection failed: ' . $e->getMessage();
        }
    }

    /**
     * @param $query
     * @return int
     */
    public function numrows($query)
    {
        $result = $this->db->query($query);
        return $result->rowCount();
    }

    /**
     * @param $query
     * @return false|PDOStatement
     */
    public function query($query)
    {
        return $this->db->query($query);
    }

    /**
     * @param $query
     * @return bool|PDOStatement
     */
    public function prepare($query)
    {
        return $this->db->prepare($query);
    }

    /**
     * @return string
     */
    public function getLastInsertId()
    {
        return $this->db->lastInsertId();
    }


}
