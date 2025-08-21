<?php

require_once __DIR__ . '/../auth/Auth.php';

use QuickBooksOnline\API\Facades\Invoice;

/**
 * Class Invoices
 */
class Invoices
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
    const INVOICE_PREFIX = 'INV-';


    /**
     *   Path to log file
     */
    const INVOICES_LOG_PATH = __DIR__ . '/../invoices.log';

    /**
     *  CRM default format number
     */
    const NUMBER_FORMAT = 1;

    /**
     *  Invoice partially paid
     */
    const PARTIALLY_PAID = 3;

    /**
     *  Invoice paid
     */
    const PAID = 2;

    /**
     * Invoice inpaid
     */
    const UNPAID = 1;

    /**
     * Invoice overdue
     */
    const OVERDUE = 4;

    /**
     *  Invoice canceled
     */
    const CANCELED = 5;

    /**
     * Invoice draft
     */
    const  DRAFT = 6;

    /**
     *  Default adjustment
     */
    const DEFAULT_ADJUSTMENT = 0.00;


    /**
     *  Invoices list which will not be pushed in QB
     */
    const BLACKLIST = [1, 2, 3];

    /**
     * @var Database
     */
    public $db;


    /**
     * @var \QuickBooksOnline\API\DataService\DataService
     */
    public $service;

    /**
     * Invoices constructor.
     */
    public function __construct()
    {
        $mode = 'live';
        $this->db = new Database();
        $this->service = Auth::getDataService($mode);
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
     * @param $invoice
     * @return int
     */
    public function isInvoiceExists($invoice)
    {
        $query = "select * from tblinvoices where quickbooks_id=?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$invoice->Id]);
        $rows = $stmt->fetchAll(PDO::FETCH_CLASS);
        return count($rows);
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
     * Generate md5 hash
     * @return string
     */
    public function appGenerateHash()
    {
        return md5(rand() . microtime() . time() . uniqid());
    }

    /**
     * @return array
     */
    public function getQbInvoices()
    {
        try {
            $invoices = $this->service->FindAll('Invoice', 0, 1000);
            return $invoices;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }


    /**
     * @return array
     */
    public function getQbInvoicesByDate()
    {
        $invoices = array();
        $date = strtotime("-2 day");
        $changedSince = date("Y-m-d", $date);
        try {
            $entities = array('Invoice');
            $data = $this->service->CDC($entities, $changedSince);
            $qbInvoices = $data->entities['Invoice'];
            if (is_array($qbInvoices) && count($qbInvoices) > 0) {
                foreach ($qbInvoices as $invoice) {
                    if ($invoice->TotalAmt != '') {
                        $invoices[] = $invoice;
                    }
                }
            }
            return $invoices;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @param $invoice
     * @return object|null
     */
    public function getInvoiceDetails($invoice)
    {
        $pinvoice = null;
        $query = "select * from tblinvoices where quickbooks_id=$invoice->Id";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $pinvoice = $row;
            }
        }
        return $pinvoice;
    }

    /**
     *
     */
    public function fixInvoiceNumber()
    {
        $invoices = $this->getQbInvoices();
        if (is_array($invoices) && count($invoices) > 0) {
            foreach ($invoices as $invoice) {
                $pinvoice = $this->getInvoiceDetails($invoice);
                if ($pinvoice != null) {
                    $query = "update tblinvoices set number=$invoice->DocNumber where id=$pinvoice->id";
                    $this->db->query($query);
                }
            }
        } else {
            echo "There are no any QB invoices found ... ";
        }
    }

    /**
     *
     */
    public function pullInvoices()
    {
        $invoices = $this->getQbInvoicesByDate();
        if (is_array($invoices) && count($invoices) > 0) {
            $i = 0;
            $clients = $this->getCustomersList();
            foreach ($invoices as $invoice) {
                $exists = $this->isInvoiceExists($invoice);
                $status = (in_array($invoice->CustomerRef, $clients) == true) ? 1 : 0;
                $this->writeLog("Current QB-InvoiceID: $invoice->Id, Invoice Ref: $invoice->DocNumber, with QB customer Ref: $invoice->CustomerRef, belongs to existing customer: $status invoice exists: $exists");
                echo "Current QB-InvoiceID: $invoice->Id, Invoice Ref: $invoice->DocNumber, with QB customer Ref: $invoice->CustomerRef, belongs to existing customer: $status invoice exists: $exists <br>";
                if ($exists == 0 && $status == 1) {
                    $id = $this->createInvoice($invoice);
                    $this->createInvoiceItems($id, $invoice);
                    $this->setNextInvoiceId();
                    $i++;
                }
            }
            $this->writeLog("Total invoices added to Perfex: $i");
            echo "Total invoices added to Perfex: $i <br>";
        } else {
            $this->writeLog('Pull Invoices from QB to Perfex - There were no new invoices found in Quickbooks');
            echo 'Pull Invoices from QB to Perfex - There were no new invoices found in Quickbooks';
        }
        $this->udpateInvoicesStatus();
    }

    /**
     *
     */
    public function udpateInvoicesStatus()
    {
        $draft = self::DRAFT;
        $cancelled = self::CANCELED;
        $query = "select * from tblinvoices where status!=$cancelled and status!=$draft";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $id = $row->id;
                $amount = $this->getInvoicePayments($id);
                if ($amount == 0) {
                    $newStatus = self::UNPAID;
                } else {
                    $newStatus = ($row->total == $amount) ? self::PAID : self::PARTIALLY_PAID;
                }
                $this->updateInvoiceStatus($id, $newStatus);
            }
        }
    }

    /**
     * @param $id
     * @param $status
     */
    public function updateInvoiceStatus($id, $status)
    {
        $query = "update tblinvoices set status='$status' where id=$id";
        $this->db->query($query);
    }


    /**
     * @param $invoiceid
     * @return float
     */
    public function getInvoicePayments($invoiceid)
    {
        $amt = 0;
        $query = "select * from tblinvoicepaymentrecords where invoiceid=$invoiceid";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $amt = $amt + $row->amount;
            }
        }
        return $amt;
    }

    /**
     * @param $invoice
     * @return string
     */
    public function getBillAddress($invoice)
    {
        $billAddr = $invoice->BillAddr;
        $line1 = $billAddr->Line1;
        $line2 = $billAddr->Line2;
        $line3 = $billAddr->Line3;

        if ($line2 == '' && $line3 == '') {
            $addr = $line1;
        }

        if ($line2 != '' && $line3 == '') {
            $addr = "$line1<br>$line2";
        }

        if ($line2 != '' && $line3 != '') {
            $addr = "$line1<br>$line2<br>$line3";
        }

        return $addr;
    }

    /**
     * @param $invoice
     * @return string
     */
    public function getBillCity($invoice)
    {
        $billAddr = $invoice->BillAddr;
        $addr = ($billAddr->City == '') ? 'N/A' : $billAddr->City;
        return $addr;
    }

    /**
     * @param $invoice
     * @return string
     */
    public function getBillState($invoice)
    {
        $billAddr = $invoice->BillAddr;
        $state = ($billAddr->CountrySubDivisionCode == '') ? 'N/A' : $billAddr->CountrySubDivisionCode;
        return $state;
    }

    /**
     * @param $invoice
     * @return string
     */
    public function getBillZip($invoice)
    {
        $billAddr = $invoice->BillAddr;
        $zip = ($billAddr->PostalCode == '') ? 'N/A' : $billAddr->PostalCode;
        return $zip;
    }

    /**
     * @param $invoice
     * @return array
     */
    public function getInvoiceItems($invoice)
    {
        $items = array();
        $lineItems = $invoice->Line;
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
     * @param $invoice
     * @param bool $time
     * @return string
     */
    public function getInvoiceDateCreated($invoice, $time = false)
    {
        $metaData = $invoice->MetaData;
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
     * @param $invoice
     * @return string
     */
    public function createInvoice($invoice)
    {
        $zip = $this->getBillZip($invoice);
        $city = $this->getBillCity($invoice);
        $state = $this->getBillState($invoice);
        $addr = $this->getBillAddress($invoice);
        $client = $this->getClientDetails($invoice->CustomerRef);
        $data = [
            $client->userid,
            $invoice->DocNumber,
            self::INVOICE_PREFIX,
            self::NUMBER_FORMAT,
            $this->getInvoiceDateCreated($invoice, true),
            $this->getInvoiceDateCreated($invoice),
            $invoice->DueDate,
            self::AU_CURRENCY,
            $this->getInvoiceSubtotalAmount($invoice),
            $this->getInvoiceTotalTax($invoice),
            $invoice->TotalAmt,
            self::DEFAULT_ADJUSTMENT,
            1,
            $this->appGenerateHash(),
            self::UNPAID,
            nl2br($invoice->CustomerMemo),
            '',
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
            'a:3:{i:0;s:1:"1";i:1;s:6:"paypal";i:2;s:6:"stripe";}',
            $invoice->Id
        ];

        $query = "insert into tblinvoices (
                            clientid, 	
                            number, 
                            prefix, 
                            number_format, 	
                            datecreated,
                            date,	
                            duedate,
                            currency,
                            subtotal,
                            total_tax,
                            total,
                            adjustment, 
                            addedfrom,
                            hash,
                            status,
                            terms,
                            discount_type,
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
                            allowed_payment_modes,
                            quickbooks_id) 
                            values (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $id = $this->db->getLastInsertId();
        return $id;
    }

    /**
     * @param $invoice
     * @return stdClass
     */
    public function getInvoiceTaxesRate($invoice)
    {
        $tax = new stdClass();
        $invoiceTax = $invoice->TxnTaxDetail;
        $taxLine = $invoiceTax->TaxLine;
        $taxLineDetail = $taxLine->TaxLineDetail;
        $tax->amount = $taxLine->Amount;
        $tax->percent = $taxLineDetail->TaxPercent;
        $tax->percentBased = $taxLineDetail->PercentBased;
        return $tax;
    }

    /**
     * @param $id
     * @param $invoice
     */
    public function createInvoiceItems($id, $invoice)
    {
        $items = $this->getInvoiceItems($invoice);
        if (count($items) > 0) {
            $i = 0;
            $amt = 0;
            foreach ($items as $item) {
                $data = [
                    $id,
                    'invoice',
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
                $itemId = $this->db->getLastInsertId();
                $this->setInvoiceItemTaxes($invoice, $id, $itemId);
            }
        }
    }


    /**
     * @param $invoice
     * @param $id
     * @param $itemId
     */
    public function setInvoiceItemTaxes($invoice, $id, $itemId)
    {
        $tax = $this->getInvoiceTaxesRate($invoice);
        $exists = $this->isTaxItemExists($id, $itemId);
        if ($exists == 0) {
            $data = [
                $itemId,
                $id,
                'invoice',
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
     * @return array
     */
    public function getPerfexInvoices()
    {
        $invoices = array();
        $query = "select * from tblinvoices";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $invoices[] = $row;
            }
        }
        return $invoices;
    }

    /**
     * @param $id
     * @param $itemid
     * @return int
     */
    public function isTaxItemExists($id, $itemid)
    {
        //$query = "select * from tblitem_tax where itemid=$itemid and rel_id=$id and rel_type='invoice'";
        $query = "select * from tblitem_tax where itemid=$itemid and rel_type='invoice'";
        $num = $this->db->numrows($query);
        return $num;
    }

    /**
     *
     */
    public function fixInvoiceTaxes()
    {
        $invoices = $this->getPerfexInvoices();
        if (count($invoices) > 0) {
            foreach ($invoices as $invoice) {
                $items = $this->getPerfexInvoiceItems($invoice->id);
                foreach ($items as $item) {
                    $exists = $this->isTaxItemExists($invoice->id, $item->id);
                    if ($exists == 0) {
                        $this->setInvoiceItemTaxes($invoice->id, $item->id);
                    }
                }
            }
        }
    }

    /**
     * @param $response
     */
    public function writeLog($response)
    {
        $data = print_r($response, true);
        $timestamp = date("Y-m-d H:i:s");
        file_put_contents(self::INVOICES_LOG_PATH, $timestamp . ' - ' . $data . PHP_EOL, FILE_APPEND);
    }

    /**
     * @param $id
     * @return integer
     */
    public function getPerfexInvoiceId($id)
    {
        $query = "select * from tblinvoices where quickbooks_id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $id = $row->id;
        }
        return $id;
    }

    /**
     * @param $id
     * @param $qbid
     */
    public function setInvoiceQBId($id, $qbid)
    {
        $query = "update tblinvoices set quickbooks_id=$qbid where id=$id";
        $this->db->query($query);
    }

    /**
     * @param $id
     * @return object
     */
    public function getPerfexInvoiceDetails($id)
    {
        $query = "select * from tblinvoices where id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $invoice = $row;
        }
        return $invoice;
    }

    /**
     * @param $id
     * @return array
     */
    public function getPerfexInvoiceItems($id)
    {
        $query = "select * from tblitemable where rel_type='invoice' and rel_id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $items[] = $row;
        }
        return $items;
    }

    /**
     * @return int
     */
    public function getNotPushedInvoices()
    {
        $id = 0;
        $blacklist = implode(',', self::BLACKLIST);
        $query = "select * from tblinvoices where quickbooks_id=0 limit 0, 1";
        //$query = "select * from tblinvoices where quickbooks_id=0 and id not in ($blacklist) limit 0, 1";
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
     * @param $item
     * @return stdClass
     */
    public function getInvoiceItemRef($item)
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
    public function prepareInvoiceLineItems($items)
    {
        foreach ($items as $item) {
            $itemRefData = $this->getInvoiceItemRef($item);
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
     * @param $id
     */
    public function pushInvoice($id)
    {
        if ($id != 0) {
            $items = $this->getPerfexInvoiceItems($id);
            $invoice = $this->getPerfexInvoiceDetails($id);
            $contact = $this->getCustomerPrimaryContact($invoice->clientid);
            $client = $this->getPerfexClientDetails($invoice->clientid);
            $customerRef = $this->getQBCustomerRef($invoice->clientid);
            $lineItems = $this->prepareInvoiceLineItems($items);
            try {
                $theResourceObj = Invoice::create([
                    "TotalAmt" => $invoice->total,
                    "DueDate" => $invoice->duedate,
                    "Line" => $lineItems,
                    "CustomerRef" => [
                        "value" => $customerRef,
                        "name" => $client->company
                    ],
                    "BillEmail" => [
                        "Address" => $contact->email
                    ],
                    "TxnTaxDetail" => [
                        "TotalTax" => $invoice->total_tax,
                        "TaxLine" => [
                            "Amount" => $invoice->total_tax,
                            "TaxLineDetail" => [
                                "TaxRateRef" => 42,
                                "PercentBased" => true,
                                "TaxPercent" => 10,
                                "NetAmountTaxable" => $invoice->subtotal
                            ],
                            "DetailType" => 'TaxLineDetail'
                        ],
                    ]
                ]);
                $resultingObj = $this->service->Add($theResourceObj);
                $this->setInvoiceQBId($invoice->id, $resultingObj->Id);
                $this->fixInvoiceNumber();
                $this->writeLog("New invoice has been pushed from Perfex to QB. PerfexID: $invoice->id QbID: $resultingObj->Id");
                echo "New invoice has been pushed from Perfex to QB. PerfexID: $invoice->id QB ID: $resultingObj->Id";
            } catch (Exception $e) {
                echo 'Caught exception: ', $e->getMessage(), "\n";
            }
        } else {
            $this->writeLog('Push Invoices Perfex to QB - There were no new invoices found in Perfex');
            echo 'Push Invoices Perfex to QB - There were no new invoices found in Perfex';
        }
    }


}