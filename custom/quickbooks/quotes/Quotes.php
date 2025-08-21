<?php

require_once __DIR__ . '/../auth/Auth.php';

use QuickBooksOnline\API\Facades\Estimate;

/**
 * Class Quotes
 */
class Quotes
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
     *  CRM invoice prefix
     */
    const QUOTE_PREFIX = 'EST-';

    /**
     *  CRM default format number
     */
    const NUMBER_FORMAT = 1;

    /**
     *  Default adjustment
     */
    const DEFAULT_ADJUSTMENT = 0.00;

    /**
     *  14 days quote expiration interval
     */
    const EXPIRE_INTERVAL_SEC = 1209600;

    /**
     *   Path to log file
     */
    const QUOTES_LOG_PATH = __DIR__ . '/../quotes.log';

    /**
     * @var Database
     */
    public $db;

    /**
     * @var \QuickBooksOnline\API\DataService\DataService
     */
    public $service;


    /**
     * Quotes constructor.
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
        file_put_contents(self::QUOTES_LOG_PATH, $timestamp . ' - ' . $data . PHP_EOL, FILE_APPEND);
    }

    /**
     * @return string
     */
    public function appGenerateHash()
    {
        return md5(rand() . microtime() . time() . uniqid());
    }


    /**
     * @param $quote
     * @return int
     */
    public function isQouteExists($quote)
    {
        $query = "select * from tblestimates where quickbooks_id=$quote->Id";
        $num = $this->db->numrows($query);
        return $num;
    }

    /**
     * @return array
     */
    public function getCustomersList()
    {
        $clients = array();
        $query = "select * from tblclients";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            if ($row->quickbooks_id != 0) {
                $clients[] = $row->quickbooks_id;
            }
        }
        return $clients;
    }

    /**
     * @return integer
     */
    public function getLastInvoiceId()
    {
        $query = "select * from tbloptions where name='next_invoice_number'";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $invoiceId = $row->value;
        }
        return $invoiceId;
    }

    /**
     * @param $id
     * @return object
     */
    public function getClientDetails($id)
    {
        $client = null;
        $query = "SELECT * FROM tblclients where quickbooks_id=$id";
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
     * @param $id
     * @return object
     */
    public function getPerfexClientDetails($id)
    {
        $query = "SELECT * FROM tblclients where userid=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $client = $row;
        }
        return $client;
    }

    /**
     *
     */
    public function setNextInvoiceId()
    {
        $oldInvoiceId = $this->getLastInvoiceId();
        $newInvoiceId = $oldInvoiceId + 1;
        $query = "update tbloptions set value='$newInvoiceId' where name='next_invoice_number'";
        $this->db->query($query);
    }

    /**
     * @param $quote
     * @return string
     */
    public function getBillAddress($quote)
    {
        $client = $this->getClientDetails($quote->CustomerRef);
        $addr = $client->address;
        return $addr;
    }

    /**
     * @param $quote
     * @return string
     */
    public function getBillCity($quote)
    {
        $client = $this->getClientDetails($quote->CustomerRef);
        $city = $client->city;
        return $city;
    }

    /**
     * @param $quote
     * @return string
     */
    public function getBillState($quote)
    {
        $client = $this->getClientDetails($quote->CustomerRef);
        $state = $client->state;
        return $state;
    }

    /**
     * @param $quote
     * @return string
     */
    public function getBillZip($quote)
    {
        $client = $this->getClientDetails($quote->CustomerRef);
        $zip = $client->zip;
        return $zip;
    }


    /**
     * @param $quote
     * @return array
     */
    public function getQuoteItems($quote)
    {
        $items = array();
        $lineItems = $quote->Line;
        if (count($lineItems) > 0) {
            foreach ($lineItems as $lineItem) {
                if ($lineItem->Description != '') {
                    $salesItemDetails = $lineItem->SalesItemLineDetail;
                    $item = new stdClass();
                    $item->amount = $lineItem->Amount;
                    $item->desc = $lineItem->Description;
                    $item->qty = $salesItemDetails->Qty;
                    $item->uprice = $salesItemDetails->UnitPrice;
                    $items[] = $item;
                }
            }
        }
        return $items;
    }


    /**
     * @param $d1
     * @return array
     */
    public function moveDateAhead($d1)
    {
        $interval = 64800;
        $ud1 = strtotime($d1);
        $ud2 = $ud1 + $interval;
        $perfexDateTime = date('Y-m-d H:i:s', $ud2);
        $pieces = explode(' ', $perfexDateTime);
        $data = [
            'pdate' => $pieces[0],
            'ptime' => $pieces[1]
        ];
        return $data;
    }

    /**
     * @param $quote
     * @param bool $time
     * @return string
     */
    public function getInvoiceDateCreated($quote, $time = false)
    {
        $metaData = $quote->MetaData;
        $data = explode('T', $metaData->LastUpdatedTime);
        $cdate = $data[0];
        $timedata = explode('-', $data[1]);
        $ctime = $timedata[0];
        $qbDateTime = "$cdate $ctime";
        $perfexDateTime = $this->moveDateAhead($qbDateTime);
        if ($time) {
            $date = $perfexDateTime['pdate'] . ' ' . $perfexDateTime['ptime'];
        } else {
            $date = $perfexDateTime['pdate'];
        }
        return $date;
    }

    /**
     * @param $invoice
     * @return float
     */
    public function getInvoiceSubtotalAmount($invoice)
    {
        $totalAmount = $invoice->TotalAmt;
        $taxObj = $invoice->TxnTaxDetail;
        $taxAmount = $taxObj->TotalTax;
        $subtotalAmount = $totalAmount - $taxAmount;
        return $subtotalAmount;
    }

    /**
     * @param $invoice
     * @return float
     */
    public function getInvoiceTotalTax($invoice)
    {
        $taxObj = $invoice->TxnTaxDetail;
        $taxAmount = $taxObj->TotalTax;
        return $taxAmount;
    }

    /**
     * @return array
     */
    public function getQbQuotes()
    {
        try {
            $quotes = $this->service->FindAll('Estimate', 0, 1000);
            return $quotes;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }


    /**
     * @return array
     */
    public function getQbQuotesByDate()
    {
        $quotes = array();
        $date = strtotime("-1 day");
        $changedSince = date("Y-m-d", $date);
        try {
            $entities = array('Estimate');
            $data = $this->service->CDC($entities, $changedSince);
            $qbQuotes = $data->entities['Estimate'];
            if (is_array($qbQuotes) && count($qbQuotes) > 0) {
                foreach ($qbQuotes as $quote) {
                    if ($quote->TotalAmt != '') {
                        $quotes[] = $quote;
                    }
                }
            }
            return $quotes;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     *
     */
    public function pullQuotes()
    {
        $quotes = $this->getQbQuotesByDate();
        if (is_array($quotes) && count($quotes) > 0) {
            $i = 0;
            foreach ($quotes as $quote) {
                $clients = $this->getCustomersList();
                $status = (in_array($quote->CustomerRef, $clients) == true) ? 1 : 0;
                $exists = $this->isQouteExists($quote);
                $this->writeLog("Quickbooks CurrentQuoteID: $quote->Id, Quote Ref: $quote->DocNumber belongs to exsting client: $status Quote exists: $exists");
                echo "Quickbooks CurrentQuoteID: $quote->Id, Quote Ref: $quote->DocNumber belongs to exsting client: $status Quote exists: $exists<br>";
                if ($exists == 0 && $status == 1) {
                    $id = $this->createQuote($quote);
                    $this->createQuoteItems($id, $quote);
                    $this->setNextInvoiceId();
                    $i++;
                }
            }
            $this->writeLog("Total quotes added from QB into Perfex: $i");
            echo "Total quotes added from QB into Perfex: $i <br>";
        } else {
            $this->writeLog('There were no new Quotes found in Quickbooks');
            echo 'There were no new Quotes found in Quickbooks';
        }
    }

    /**
     *
     */
    public function fixQouteExpirationDates()
    {
        $quotes = $this->getQbQuotes();
        if (is_array($quotes) && count($quotes) > 0) {
            foreach ($quotes as $quote) {
                $pq = $this->getPefexQuoteDetails($quote);
                $expDate = $this->getQuoteExpirationDate($quote);
                $this->setQuoteExpirationDate($pq->id, $expDate);
            }
        }
    }

    /**
     * @param $id
     * @param $expDate
     */
    public function setQuoteExpirationDate($id, $expDate)
    {
        $query = "update tblestimates set expirydate='$expDate' where id=$id";
        $this->db->query($query);
        echo "Quote with ID: $id expiration date set to $expDate <br>";
    }


    /**
     * @param $quote
     * @return false|string
     */
    public function getQuoteExpirationDate($quote)
    {
        $expDate = $quote->ExpirationDate;
        if ($expDate != '') {
            return $expDate;
        } else {
            $qdate = $this->getInvoiceDateCreated($quote);
            $d1 = strtotime($qdate);
            $expDate = $d1 + self::EXPIRE_INTERVAL_SEC;
            return date('Y-m-d', $expDate);
        }
    }

    /**
     * @param $quote
     * @return int
     */
    public function createQuote($quote)
    {
        $zip = $this->getBillZip($quote);
        $city = $this->getBillCity($quote);
        $state = $this->getBillState($quote);
        $addr = $this->getBillAddress($quote);
        $expDate = $this->getQuoteExpirationDate($quote);
        $client = $this->getClientDetails($quote->CustomerRef);
        $data = [
            $client->userid,
            $quote->DocNumber,
            self::QUOTE_PREFIX,
            1,
            $this->appGenerateHash(),
            $this->getInvoiceDateCreated($quote, true),
            $this->getInvoiceDateCreated($quote),
            $expDate,
            self::AU_CURRENCY,
            $this->getInvoiceSubtotalAmount($quote),
            $this->getInvoiceTotalTax($quote),
            $quote->TotalAmt,
            self::DEFAULT_ADJUSTMENT,
            1,
            $this->getInvoiceDateCreated($quote, true),
            nl2br($quote->CustomerMemo),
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
            0,
            'signature.png',
            $quote->Id
        ];

        $query = "insert into tblestimates 
                        (clientid, 
                         number,
                         prefix,
                         number_format,
                         hash,
                         datecreated,
                         date,
                         expirydate,
                         currency,
                         subtotal,
                         total_tax,
                         total,
                         adjustment,
                         addedfrom,
                         invoiced_date,
						 terms,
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
                         include_shipping,
                         signature,
                         quickbooks_id                            
                         )  values (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $id = $this->db->getLastInsertId();
        return $id;
    }

    /**
     * @param $id
     * @param $quote
     */
    public function createQuoteItems($id, $quote)
    {
        $items = $this->getQuoteItems($quote);
        if (count($items) > 0) {
            $i = 0;
            $amt = 0;
            foreach ($items as $item) {
                $data = [
                    $id,
                    'estimate',
                    nl2br($item->desc),
                    '',
                    $item->qty,
                    $item->uprice,
                    ''
                ];
                $query = "insert into tblitemable 
                        (rel_id,
                        rel_type,
                        description,
                        long_description,
                        qty,
                        rate,
                        unit) values(?,?,?,?,?,?,?)";
                $i++;
                $amt = $amt + ($item->qty * $item->uprice);
                $stmt = $this->db->prepare($query);
                $stmt->execute($data);
                $itemid = $this->db->getLastInsertId();
                $this->setQuoteItemTaxes($quote, $id, $itemid);
            }
        }
    }

    /**
     * @param $id
     * @param $itemid
     * @return int
     */
    public function isTaxItemExists($id, $itemid)
    {
        //$query = "select * from tblitem_tax where itemid=$itemid and rel_id=$id and rel_type='estimate'";
        $query = "select * from tblitem_tax where itemid=$itemid  and rel_type='estimate'";
        $num = $this->db->numrows($query);
        return $num;
    }

    /**
     * @return array
     */
    public function getPerfexQuotes()
    {
        $quotes = array();
        $query = "select * from tblestimates";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $quotes[] = $row;
            }
        }
        return $quotes;
    }

    /**
     * @param $id
     * @return array
     */
    public function getPerfexQuoteItems($id)
    {
        $query = "select * from tblitemable where rel_type='estimate' and rel_id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $items[] = $row;
        }
        return $items;
    }


    /**
     * @param $quote
     * @return stdClass
     */
    public function getQuoteTaxesRate($quote)
    {
        $tax = new stdClass();
        $quoteTax = $quote->TxnTaxDetail;
        $taxLine = $quoteTax->TaxLine;
        $taxLineDetail = $taxLine->TaxLineDetail;
        $tax->amount = $taxLine->Amount;
        $tax->percent = $taxLineDetail->TaxPercent;
        $tax->percentBased = $taxLineDetail->PercentBased;
        return $tax;
    }

    /**
     * @param $id
     * @param $itemid
     */
    public function setQuoteItemTaxes($quote, $id, $itemid)
    {
        $tax = $this->getQuoteTaxesRate($quote);
        $exists = $this->isTaxItemExists($id, $itemid);
        if ($exists == 0) {
            $data = [
                $itemid,
                $id,
                'estimate',
                $tax->percent,
                'GST'
            ];
            $query = "insert into tblitem_tax 
                     (itemid,
                      rel_id,
                      rel_type,
                      taxrate,
                      taxname) values(?,?,?,?,?)";
            $stmt = $this->db->prepare($query);
            $stmt->execute($data);
        }
    }

    /**
     * @param $id
     * @return object
     */
    public function getPerfexQuoteDetails($id)
    {
        $query = "select * from tblestimates where id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $quote = $row;
        }
        return $quote;
    }

    /**
     *
     */
    public function fixQuoteTaxes()
    {
        $quotes = $this->getPerfexQuotes();
        if (count($quotes) > 0) {
            foreach ($quotes as $quote) {
                $items = $this->getPerfexQuoteItems($quote->id);
                foreach ($items as $item) {
                    $exists = $this->isTaxItemExists($quote->id, $item->id);
                    if ($exists == 0) {
                        $this->setQuoteItemTaxes($quote->id, $item->id);
                    }
                }
            }
        }
    }

    /**
     * @param $quote
     * @return object|null
     */
    public function getPefexQuoteDetails($quote)
    {
        $pquote = null;
        $query = "select * from tblestimates where quickbooks_id=$quote->Id";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $pquote = $row;
            }
        }
        return $pquote;
    }

    /**
     *
     */
    public function fixQoutesNumbers()
    {
        $quotes = $this->getQbQuotes();
        if (is_array($quotes) && count($quotes) > 0) {
            foreach ($quotes as $quote) {
                $pquote = $this->getPefexQuoteDetails($quote);
                if ($pquote != null) {
                    $query = "update tblestimates set number=$quote->DocNumber where id=$pquote->id";
                    $this->db->query($query);
                }
            }
        }
    }

    /**
     * @param $id
     * @return integer
     */
    public function getQBCustomerRef($id)
    {
        $query = "select * from tblclients where userid=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $customerRef = $row->quickbooks_id;
        }
        return $customerRef;
    }

    /**
     * @param $item
     * @return stdClass
     */
    public function getQuoteItemRef($item)
    {
        $itemData = new stdClass();
        $data = [
            $item->description,
            $item->long_description,
            $item->rate
        ];
        $query = "select * from tblitems where description=? and long_description=? and rate=?";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $rows = $stmt->fetchAll(PDO::FETCH_CLASS);
        if (count($rows) > 0) {
            foreach ($rows as $row) {
                $itemData->itemRef = $row->quickbooks_id;
                $itemData->itemName = $row->long_description;
            }
        } else {
            $itemData->itemRef = 25;
            $itemData->itemName = 'Video Services';
        }
        return $itemData;
    }

    /**
     * @param $items
     * @return array
     */
    public function prepareQuoteLineItems($items)
    {
        foreach ($items as $item) {
            $itemRefData = $this->getQuoteItemRef($item);
            $desc = ($item->description == '') ? $item->long_description : $item->description;
            $data[] = [
                'Amount' => round(($item->rate * $item->qty), 2),
                'Description' => $desc,
                "DetailType" => "SalesItemLineDetail",
                "SalesItemLineDetail" => [
                    "ItemRef" => [
                        "value" => $itemRefData->itemRef,
                        "name" => $itemRefData->itemName
                    ],
                    "UnitPrice" => $item->rate,
                    "Qty" => $item->qty,
                    "TaxCodeRef" => [
                        "value" => 21
                    ]
                ]
            ];
        }
        return $data;
    }

    /**
     * @return int
     */
    public function getNotPushedQuotes()
    {
        $id = 0;
        $query = "select * from tblestimates where quickbooks_id=0 limit 0,1";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $id = $row->id;
            }
        }
        return $id;
    }

    /**
     * @param $userid
     * @return object
     */
    public function getCustomerPrimaryContact($userid)
    {
        $query = "select * from tblcontacts where userid=$userid and is_primary=1";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $user = $row;
        }
        return $user;
    }

    /**
     * @param $id
     */
    public function pushQuote($id)
    {
        if ($id != 0) {
            try {
                $items = $this->getPerfexQuoteItems($id);
                $quote = $this->getPerfexQuoteDetails($id);
                $lineItems = $this->prepareQuoteLineItems($items);
                $client = $this->getPerfexClientDetails($quote->clientid);
                $customerRef = $this->getQBCustomerRef($quote->clientid);
                $contact = $this->getCustomerPrimaryContact($quote->clientid);
                $theResourceObj = Estimate::create([
                    "Line" => $lineItems,
                    "TxnTaxDetail" => [
                        "TotalTax" => $quote->total_tax,
                        "TaxLine" => [
                            "Amount" => $quote->total_tax,
                            "TaxLineDetail" => [
                                "TaxRateRef" => 42,
                                "PercentBased" => true,
                                "TaxPercent" => 10,
                                "NetAmountTaxable" => $quote->subtotal
                            ],
                            "DetailType" => 'TaxLineDetail'
                        ],
                    ],
                    "CustomerRef" => [
                        "value" => $customerRef,
                        "name" => $client->company
                    ],
                    "CustomerMemo" => [
                        "value" => "Thank you for your business and have a great day!"
                    ],
                    "TotalAmt" => $quote->total,
                    "ApplyTaxAfterDiscount" => false,
                    "BillEmail" => [
                        "Address" => $contact->email
                    ]
                ]);
                $resultingObj = $this->service->Add($theResourceObj);
                $this->setQuoteQbId($id, $resultingObj->Id);
                $this->fixQoutesNumbers();
                $this->writeLog("New Quote has been pushed into QB from Perfex, PerfexID:$id QbId:$resultingObj->Id");
                echo "New Quote has been pushed into QB from Perfex, PerfexID:$id QbId:$resultingObj->Id";
            } catch (Exception $e) {
                echo 'Caught exception: ', $e->getMessage(), "\n";
            }
        } else {
            $this->writeLog('Push Quotes from Perfex to QB: There were no new Quotes found in Perfex');
            echo 'Push Quotes from Perfex to QB: There were no new Quotes found in Perfex';
        }
    }

    /**
     * @param $id
     * @param $qbid
     */
    public function setQuoteQbId($id, $qbid)
    {
        $query = "update tblestimates set  quickbooks_id=$qbid where id=$id";
        $this->db->query($query);
    }

}