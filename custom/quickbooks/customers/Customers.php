<?php

require_once __DIR__ . '/../auth/Auth.php';

use QuickBooksOnline\API\Facades\Customer;

/**
 * Class Customers
 */
class Customers
{

    /**
     *  Australian country code in CRM
     */
    const AU_CODE = 14;

    /**
     * Australian currency code in CRM
     */
    const AU_CURRENCY = 3;

    /**
     *  Contact default hashed password, corresponds to: 123123
     */
    const DEFAULT_PASSWORD = '$P$Be1LVicdQJb9CwOg5WgEz6xnq8SCqT/';


    /**
     *   Path to log file
     */
    const CUSTOMERS_LOG_PATH = __DIR__ . '/../customers.log';

    /**
     * @var Database
     */
    public $db;

    /**
     * @var \QuickBooksOnline\API\DataService\DataService
     */
    public $service;

    /**
     * Customers constructor.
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
        $timestamp = date("Y-m-d H:i:s");
        file_put_contents(self::CUSTOMERS_LOG_PATH, $timestamp . ' - ' . $data . PHP_EOL, FILE_APPEND);
    }

    /**
     * @param $customer
     * @return int
     */
    public function isCustomerExists($customer)
    {
        $query = "select userid from tblclients where quickbooks_id=$customer->Id";
        $num = $this->db->numrows($query);
        return $num;
    }

    /**
     * @param $userid
     * @return integer
     */
    public function getCustomerQbId($userid)
    {
        $query = "select userid, quickbooks_id from tblclients where userid=$userid";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $qbid = $row->quickbooks_id;
        }
        return $qbid;
    }

    /**
     * @param $id
     */
    public function makeLogEntryProcessed($id)
    {
        $query = "update tblactivity_log set processed=1 where id=$id";
        $this->db->query($query);
    }

    /**
     * @param $string
     * @param string $start
     * @param string $end
     * @return string
     */
    public function getBetween($string, $start = "", $end = "")
    {
        $r = explode($start, $string);
        if (isset($r[1])) {
            $r = explode($end, $r[1]);
            return $r[0];
        }
        return '';
    }

    /**
     * @return array
     */
    public function getChangedCustomers()
    {
        $users = [];
        $query = "select * from tblactivity_log 
                where  (description like '%Customer Info Updated%' or  description like '%Contact Updated%')  and 
                        processed=0 and
                        staffid!='' and 
                        staffid!='[CRON]'";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $token1 = '[ID:';
            $token2 = ']';
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $users[] = $this->getBetween($row->description, $token1, $token2);
                $this->makeLogEntryProcessed($row->id);
            }
            $jsonUsers = json_encode($users);
            $this->writeLog("These customers will be updated (PerfexData): $jsonUsers");
            echo "<br>These customers will be updated (PerfexData): $jsonUsers<br>";
        } else {
            $this->writeLog('There are no recent changed customers in the system');
            echo "There are no recent changed customers in the system<br>";
        }
        return $users;
    }

    /**
     * @return array
     */
    public function getVerifiedCustomers()
    {
        $clients = array();
        $query = "select userid from tblclients where quickbooks_id<>0";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $clients[] = $row->userid;
            }
        }
        return $clients;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactAddress($customer)
    {
        $billAddr = $customer->BillAddr;
        $addr = "$billAddr->Line1 $billAddr->Line2 $billAddr->Line3";
        return $addr;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactEmail($customer)
    {
        $primaryEmail = $customer->PrimaryEmailAddr;
        if (is_object($primaryEmail) && $primaryEmail->Address != '') {
            $email = $primaryEmail->Address;
        } else {
            $email = ' ';
        }
        return $email;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactPrimaryPhone($customer)
    {
        $primaryPhone = $customer->PrimaryPhone;
        if (is_object($primaryPhone) && $primaryPhone->FreeFormNumber != '') {
            $phone = $primaryPhone->FreeFormNumber;
        } else {
            $phone = ' ';
        }
        return $phone;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactMobilePhone($customer)
    {
        $mobilePhone = $customer->Mobile;
        if (is_object($mobilePhone) && $mobilePhone->FreeFormNumber != '') {
            $phone = $mobilePhone->FreeFormNumber;
        } else {
            $phone = ' ';
        }
        return $phone;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactPhone($customer)
    {
        $mobilePhone = $this->getContactMobilePhone($customer);
        $primaryPhone = $this->getContactPrimaryPhone($customer);
        $phone = ($primaryPhone == ' ') ? $mobilePhone : $primaryPhone;
        return $phone;
    }

    /**
     * @return array
     */
    public function getQbCustomersByDate()
    {
        $customers = array();
        $date = strtotime("-1 day");
        $changedSince = date("Y-m-d", $date);
        try {
            $entities = array('Customer');
            $data = $this->service->CDC($entities, $changedSince);
            $qbCustomers = $data->entities['Customer'];
            if (is_array($qbCustomers) && count($qbCustomers) > 0) {      
                foreach ($qbCustomers as $customer) {
                    $customers[] = $customer;
                }
            }
            return $customers;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     *
     */
    public function pullCustomers()
    {
        $customers = $this->getQbCustomersByDate();
        if (is_array($customers) && count($customers) > 0) {
            $i = 0;
            $j = 0;
            foreach ($customers as $customer) {
                $exists = $this->isCustomerExists($customer);
                $this->writeLog("CustomerID $customer->Id, Company Name: $customer->CompanyName, Exists: $exists");
                echo "CustomerID $customer->Id, Company Name: $customer->CompanyName, Exists: $exists<br>";
                if ($exists == 0 and $customer->CompanyName != '') {
                    $userid = $this->createCustomer($customer);
                    $this->createContact($userid, $customer);
                    $i++;
                } else {
                    $this->updatePerfexCustomer($customer);
                    $j++;
                }
            }
            $this->writeLog("Total customers added: $i ");
            $this->writeLog("Total customers updated: $j");
            echo "Total customers added: $i <br>";
            echo "Total customers updated: $j <br>";
        } else {
            $this->writeLog('There were no new customers found in Quickbooks');
            echo 'There were no new customers found in Quickbooks';
        }
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactCity($customer)
    {
        $billAddr = $customer->BillAddr;
        $city = ($billAddr->City == '') ? ' ' : $billAddr->City;
        return $city;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactZip($customer)
    {
        $billAddr = $customer->BillAddr;
        $zip = ($billAddr->PostalCode == '') ? ' ' : $billAddr->PostalCode;
        return $zip;
    }

    /**
     * @param $customer
     * @return string
     */
    public function getContactState($customer)
    {
        $billAddr = $customer->BillAddr;
        $state = ($billAddr->CountrySubDivisionCode == '') ? ' ' : $billAddr->CountrySubDivisionCode;
        return $state;
    }

    /**
     * @param $customer
     * @return int
     */
    public function createCustomer($customer)
    {
        $zip = $this->getContactZip($customer);
        $city = $this->getContactCity($customer);
        $state = $this->getContactState($customer);
        $phone = $this->getContactPhone($customer);
        $now = date('Y-m-d H:i:s', time());
        $addr = $this->getContactAddress($customer);
        $status = ($customer->Active == true) ? 1 : 0;
        $data = [
            $customer->CompanyName,
            $phone,
            self::AU_CODE,
            $city,
            $zip,
            $state,
            $addr,
            $now,
            $status,
            $addr,
            $city,
            $state,
            $zip,
            self::AU_CODE,
            $addr,
            $city,
            $state,
            $zip,
            self::AU_CODE,
            self::AU_CURRENCY,
            1,
            1,
            $customer->Id
        ];

        $query = "insert into tblclients
                (company,
                 phonenumber,
                 country,
                 city,
                 zip,
                 state,
                 address,
                 datecreated,
                 active,
                 billing_street,
                 billing_city,
                 billing_state,
                 billing_zip,
                 billing_country,
                 shipping_street,
                 shipping_city,
                 shipping_state,
                 shipping_zip,
                 shipping_country,
                 default_currency,
                 registration_confirmed,
                 addedfrom,
                 quickbooks_id) 
                 values (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $id = $this->db->getLastInsertId();
        $this->writeLog("New customer: $customer->CompanyName with ID: $id and QbID: $customer->Id was created in Perfex");
        echo "New customer: $customer->CompanyName with ID: $id and QbID: $customer->Id was created in Perfex<br>";
        return $id;
    }

    /**
     * @param $customer
     * @return integer
     */
    public function getPerfexUserId($customer)
    {
        $query = "select * from tblclients where quickbooks_id=$customer->Id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $id = $row->userid;
        }
        return $id;
    }

    /**
     * @param $customer
     */
    public function updatePerfexCustomer($customer)
    {
        $userid = $this->getPerfexUserId($customer);
        $zip = $this->getContactZip($customer);
        $city = $this->getContactCity($customer);
        $state = $this->getContactState($customer);
        $phone = $this->getContactPhone($customer);
        $addr = $this->getContactAddress($customer);
        $data = [
            $customer->CompanyName,
            $phone,
            $city,
            $zip,
            $state,
            $addr,
            $addr,
            $city,
            $state,
            $zip,
            $addr,
            $city,
            $state,
            $zip
        ];
        $query = "update tblclients set 
                  company=?,
                  phonenumber=?,
                  city=?,
                  zip=?,
                  state=?,
                  address=?,
                  billing_street=?,
                  billing_city=?,
                  billing_state=?,
                  billing_zip=?,
                  shipping_street=?,
                  shipping_city=?,
                  shipping_state=?,
                  shipping_zip=?
                  where userid=$userid";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
//      $this->updatePerfexContact($userid, $customer);    *** Function removed due to issues where there are more than 1 contact already in Perfex, the updatePerfexContact command is overwriting all Perfex contacts with the information from QB ***
    }

    /**
     * @param $userid
     * @param $customer
     */
    public function updatePerfexContact($userid, $customer)
    {
        $email = $this->getContactEmail($customer);
        $phone = $this->getContactPhone($customer);
        $fname = ($customer->GivenName == '') ? ' ' : $customer->GivenName;
        $lname = ($customer->FamilyName == '') ? ' ' : $customer->FamilyName;
        $title = ($customer->Title == '') ? ' ' : $customer->Title;
        $data = [
            $fname,
            $lname,
            $email,
            $phone,
            $title
        ];
        $query = "update tblcontacts set 
                firstname=?, 	
                lastname=?, 
                email=?,
                phonenumber=?,
                title=? where userid=$userid";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $this->writeLog("Customer with id $userid and QbId: $customer->Id was updated");
        echo "Customer with id $userid and QbId: $customer->Id was updated <br>";
        echo "<br>==============================================================================================<br>";
    }

    /**
     * @param $userid
     * @param $customer
     */
    public function createContact($userid, $customer)
    {
        $email = $this->getContactEmail($customer);
        $phone = $this->getContactPhone($customer);
        $now = date('Y-m-d H:i:s', time());
        $fname = ($customer->GivenName == '') ? ' ' : $customer->GivenName;
        $lname = ($customer->FamilyName == '') ? ' ' : $customer->FamilyName;
        $title = ($customer->Title == '') ? ' ' : $customer->Title;
        $data = [
            $userid,
            $fname,
            $lname,
            $email,
            $phone,
            $title,
            $now,
            self::DEFAULT_PASSWORD,
            $now
        ];
        $query = "insert into tblcontacts 
                (userid,	
                firstname, 	
                lastname, 
                email,
                phonenumber,
                title,
                datecreated,
                password,
                email_verified_at) 
                values(?,?,?,?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
    }

    /**
     * @param $userid
     * @return object
     */
    public function getClientDetails($userid)
    {
        $client = null;
        $query = "SELECT * FROM tblclients where userid=$userid";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $client = $row;
            }
        }
        return $client;
    }

    /**
     * @param $userid
     * @return object
     */
    public function getContactData($userid)
    {
        $contact = null;
        $query = "select * from tblcontacts where userid=$userid and is_primary=1";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $contact = $row;
            }
        }
        return $contact;
    }

    /**
     * @param $userid
     * @param $qbid
     */
    public function setClientQBId($userid, $qbid)
    {
        $query = "update tblclients set quickbooks_id=$qbid where userid=$userid";
        $this->db->query($query);
    }

    /**
     * @return integer
     */
    public function getNotPushedClients()
    {
        $id = 0;
        $query = "SELECT * FROM tblclients where quickbooks_id=0 limit 0,1";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $id = $row->userid;
            }
        }
        return $id;
    }

    /**
     * @param $userid
     */
    public function pushClient($userid)
    {
        if ($userid != 0) {
            $contact = $this->getContactData($userid);
            $client = $this->getClientDetails($userid);
            $status = ($client->active == 1) ? true : false;
            try {
                $theResourceObj = Customer::create([
                    "BillAddr" => [
                        "Line1" => str_replace('<br />', '', $client->address),
                        "City" => $client->city,
                        "Country" => "AU",
                        "CountrySubDivisionCode" => $client->state,
                        "PostalCode" => $client->zip
                    ],
                    "ShipAddr" => [
                        "Line1" => str_replace('<br />', '', $client->address),
                        "City" => $client->city,
                        "Country" => "AU",
                        "CountrySubDivisionCode" => $client->state,
                        "PostalCode" => $client->zip
                    ],
                    "Notes" => "Customer pushed from Perfex CRM",
                    "Title" => "",
                    "GivenName" => $contact->firstname,
                    "MiddleName" => " ",
                    "FamilyName" => $contact->lastname,
                    "Suffix" => " ",
                    "FullyQualifiedName" => "$contact->firstname $contact->lastname",
                    "CompanyName" => $client->company,
                    "DisplayName" => $client->company,
                    "Active" => $status,
                    "PrimaryPhone" => [
                        "FreeFormNumber" => $contact->phonenumber
                    ],
                    "PrimaryEmailAddr" => [
                        "Address" => $contact->email
                    ]
                ]);
                $resultingObj = $this->service->Add($theResourceObj);
                $this->setClientQBId($userid, $resultingObj->Id);
                $this->writeLog("New customer was pushed to QB: UserID=$userid QBId=$resultingObj->Id");
                echo "New customer was pushed to QB: UserID=$userid QBId=$resultingObj->Id";
            } catch (Exception $e) {
                echo 'Caught exception: ', $e->getMessage(), "\n";
            }
        } else {
            $this->writeLog('There is no new customers in the Perfex CRM');
            echo "There is no new customers in the Perfex CRM";
        }
    }

    /**
     * @param $userid
     */
    public function updateQBCustomer($userid)
    {
        $contact = $this->getContactData($userid);
        $client = $this->getClientDetails($userid);
        $status = ($client->active == 1) ? true : false;
        try {
            $customer = $this->service->FindById('customer', $client->quickbooks_id);
            $theResourceObj = Customer::update($customer, [
                "BillAddr" => [
                    "Line1" => str_replace('<br />', '', $client->address),
                    "City" => $client->city,
                    "Country" => "AU",
                    "CountrySubDivisionCode" => $client->state,
                    "PostalCode" => $client->zip
                ],
                "ShipAddr" => [
                    "Line1" => str_replace('<br />', '', $client->address),
                    "City" => $client->city,
                    "Country" => "AU",
                    "CountrySubDivisionCode" => $client->state,
                    "PostalCode" => $client->zip
                ],
                "Notes" => " ",
                "Title" => "",
                "GivenName" => $contact->firstname,
                "MiddleName" => " ",
                "FamilyName" => $contact->lastname,
                "Suffix" => " ",
                "FullyQualifiedName" => "$contact->firstname $contact->lastname",
                "CompanyName" => $client->company,
                "DisplayName" => $client->company,
                "Active" => $status,
                "PrimaryPhone" => [
                    "FreeFormNumber" => $contact->phonenumber
                ],
                "PrimaryEmailAddr" => [
                    "Address" => $contact->email
                ]
            ]);
            $resultingObj = $this->service->Update($theResourceObj);
            $this->writeLog("Client with ID: $userid and QbID: $resultingObj->Id has been updated in Quickbooks");
            echo "Client with ID: $userid and QbID: $resultingObj->Id has been updated in Quickbooks <br>";
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

}