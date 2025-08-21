<?php

require_once __DIR__ . '/../auth/Auth.php';
require_once __DIR__ . '/../invoices/Invoices.php';

use QuickBooksOnline\API\Facades\Payment;

/**
 * Class Payments
 */
class Payments
{
    /**
     *   Invoice paid
     */
    const PAID = 2;

    /**
     *  Invoice draft
     */
    const DRAFT = 6;

    /**
     * Invoice unpaid
     */
    const UNPAID = 1;

    /**
     *  Invoice overdue
     */
    const OVERDUE = 4;

    /**
     *  Invoice cancelled
     */
    const CANCELLED = 5;


    /**
     *   Invoice partially paid
     */
    const PARTIALLY_PAID = 3;

    /**
     *   Path to log file
     */
    const PAYMENTS_LOG_PATH = __DIR__ . '/../payments.log';

    /**
     * @var Database
     */
    public $db;

    /**
     * @var \QuickBooksOnline\API\DataService\DataService
     */
    public $service;

    /**
     * Payments constructor.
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
        file_put_contents(self::PAYMENTS_LOG_PATH, $timestamp . ' - ' . $data . PHP_EOL, FILE_APPEND);
    }

    /**
     * @param $payment
     * @return stdClass
     */
    public function getPaymentDetails($payment)
    {
        $lineItem = $payment->Line;
        $linkedTxn = $lineItem->LinkedTxn;
        $p = new stdClass();
        $p->date = $payment->TxnDate;
        $p->amount = $lineItem->Amount;
        $p->invoiceid = $linkedTxn->TxnId;
        return $p;
    }

    /**
     * @return array
     */
    public function getInvoicesList()
    {
        $invoices = array();
        $query = "select * from tblinvoices";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            if ($row->quickbooks_id != 0) {
                $invoices[] = $row->quickbooks_id;
            }
        }
        return $invoices;
    }

    /**
     * @param $payment
     * @return int
     */
    public function isPaymentExists($payment)
    {
        $query = "select * from tblinvoicepaymentrecords where quickbooks_id=$payment->Id";
        $num = $this->db->numrows($query);
        return $num;
    }


    /**
     * @param $payment
     * @param bool $time
     * @return string
     */
    public function getPaymentDateCreated($payment, $time = false)
    {
        $metaData = $payment->MetaData;
        $data = explode('T', $metaData->CreateTime);
        $cdate = $data[0];
        $timedata = explode('-', $data[1]);
        if ($time) {
            $ctime = $timedata[0];
            $date = "$cdate $ctime";
        } else {
            $date = $cdate;
        }
        return $date;
    }

    /**
     * @return array
     */
    public function getQbPayments()
    {
        try {
            $payments = $this->service->FindAll('Payment', 0, 1000);
            return $payments;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @return array
     */
    public function getQbPaymentsByDate()
    {
        $payments = array();
        $date = strtotime("-1 day");
        $changedSince = date("Y-m-d", $date);
        try {
            $entities = array('Payment');
            $data = $this->service->CDC($entities, $changedSince);
            $qbPayments = $data->entities['Payment'];
            if (is_array($qbPayments) && count($qbPayments) > 0) {
                foreach ($qbPayments as $payment) {
                    $payments[] = $payment;
                }
            }
            return $payments;
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     *
     */
    public function pullPayments()
    {
        $payments = $this->getQbPaymentsByDate();
        if (is_array($payments) && count($payments) > 0) {
            $i = 0;
            $invoices = $this->getInvoicesList();
            foreach ($payments as $payment) {
                $pdata = $this->getPaymentDetails($payment);
                $status = (in_array($pdata->invoiceid, $invoices) == true) ? 1 : 0;
                $exists = $this->isPaymentExists($payment);
                $this->writeLog("Pull Payments from QB to Perfex - Payment ID: $payment->Id for amount: $pdata->amount belongs to existing invoice $status & payment exists: $exists");
                echo "Pull Payments from QB to Perfex - Payment ID: $payment->Id for amount: $pdata->amount belongs to existing invoice $status & payment exists: $exists <br>";
                if ($exists == 0 && $status == 1) {
                    $this->createPayment($payment);
                    $i++;
                }
            }
            $this->writeLog("Total payments added into Perfex from Quickbooks: $i");
            echo "Total payments added into Perfex from Quickbooks: $i <br>";
        } else {
            $this->writeLog('Pull Payments from QB to Perfex - There were no new payments found in Quickbooks');
            echo 'Pull Payments from QB to Perfex - There were no new payments found in Quickbooks';
        }
    }

    /**
     * @param $id
     * @return integer
     */
    public function getCrmInvoiceId($id)
    {
        $query = "select * from tblinvoices where quickbooks_id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $id = $row->id;
        }
        return $id;
    }

    /**
     * @param $payment
     */
    public function createPayment($payment)
    {
        $pdata = $this->getPaymentDetails($payment);
        $invoiceid = $this->getCrmInvoiceId($pdata->invoiceid);
        $data = [
            $invoiceid,
            $pdata->amount,
            ' ',
            $payment->TxnDate,
            $this->getPaymentDateCreated($payment, true),
            ' ',
            $payment->Id
        ];
        $query = "insert into tblinvoicepaymentrecords 
                    (invoiceid,
                    amount,
                    paymentmode,
                    date,
                    daterecorded,
                    transactionid,
                    quickbooks_id) values(?,?,?,?,?,?,?)";
        $stmt = $this->db->prepare($query);
        $stmt->execute($data);
        $this->updateInvoiceStatus($invoiceid);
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
     * @param $invoiceid
     */
    public function updateInvoiceStatus($invoiceid)
    {

        $invoice = $this->getInvoiceDetails($invoiceid);
        if ($invoice->status != self::DRAFT && $invoice->status != self::CANCELLED) {
            $amount = $this->getInvoicePayments($invoiceid);
            if ($amount == 0) {
                $newStatus = self::UNPAID;
            } else {
                $newStatus = ($invoice->total == $amount) ? self::PAID : self::PARTIALLY_PAID;
            }
            $query = "update tblinvoices set status='$newStatus' where id=$invoiceid";
            $this->db->query($query);
        }
    }

    /**
     * @param $invoiceid
     * @return object
     */
    public function getInvoiceDetails($invoiceid)
    {
        $query = "select * from tblinvoices where id=$invoiceid";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $invoice = $row;
        }
        return $invoice;
    }


    /**
     * @return int
     */
    public function getNotPushedPayments()
    {
        $id = 0;
        $blacklist = implode(',', Invoices::BLACKLIST);
        $query = "select * from tblinvoicepaymentrecords where quickbooks_id=0 limit 0,1";
        //$query = "select * from tblinvoicepaymentrecords where quickbooks_id=0 and id not in ($blacklist) limit 0,1";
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
     * @param $id
     * @return object
     */
    public function getPerfexPaymentDetails($id)
    {
        $query = "select * from tblinvoicepaymentrecords where id=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $payment = $row;
        }
        return $payment;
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
     * @return object
     */
    public function getPerfexClientDetails($id)
    {
        $query = "select * from tblclients where userid=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_OBJ)) {
            $client = $row;
        }
        return $client;
    }

    /**
     * @param $id
     * @param $qbid
     */
    public function setPaymentQbId($id, $qbid)
    {
        $query = "update tblinvoicepaymentrecords set quickbooks_id=$qbid where id=$id";
        $this->db->query($query);
    }

    /**
     * @param $id
     */
    public function pushPayment($id)
    {
        if ($id != 0) {
            $payment = $this->getPerfexPaymentDetails($id);
            $invoice = $this->getPerfexInvoiceDetails($payment->invoiceid);
            $client = $this->getPerfexClientDetails($invoice->clientid);
            try {
                $theResourceObj = Payment::create([
                    "CustomerRef" =>
                        [
                            "name" => $client->company,
                            "value" => $client->quickbooks_id
                        ],
                    "TotalAmt" => $payment->amount,
                    "DocNumber" => $invoice->number,
                    "Line" => [
                        [
                            "Amount" => $payment->amount,
                            "LinkedTxn" => [
                                [
                                    "TxnId" => $invoice->quickbooks_id,
                                    "TxnType" => "Invoice"
                                ]]
                        ]]
                ]);
                $resultingObj = $this->service->Add($theResourceObj);
                $this->setPaymentQbId($id, $resultingObj->Id);
                $this->writeLog("New payment has been pushed into QB from Perfex, PerfexID:$id QbId: $resultingObj->Id for amount $payment->amount");
                echo "New payment has been pushed into QB from Perfex, PerfexID:$id QbId: $resultingObj->Id for amount $payment->amount";
            } catch (Exception $e) {
                echo 'Caught exception: ', $e->getMessage(), "\n";
            }
        } else {
            $this->writeLog('Push payments from Perfex into QB - There were no new payments found in Perfex');
            echo 'Push payments from Perfex into QB - There were no new payments found in Perfex';
        }
    }
}