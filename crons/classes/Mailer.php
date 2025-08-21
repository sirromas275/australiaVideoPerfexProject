<?php

require_once '/home/thinkvpc/public_html/portal/vendor/phpmailer/src/SMTP.php';
require_once '/home/thinkvpc/public_html/portal/vendor/phpmailer/src/Exception.php';
require_once '/home/thinkvpc/public_html/portal/vendor/phpmailer/src/PHPMailer.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Class Mailer
 */
class Mailer
{

    /**
     *    Display Debug info
     */
    const SMTP_DEBUG = '1';

    /**
     *   Use smtp auth
     */
    const SMTP_AUTH = 'true';

    /**
     *  SMTP port
     */
    const SMTP_PORT = '465';

    /**
     *   SMTP server
     */
    const SMTP_SERVER = 'smtp.zoho.com.au';

    /**
     *   SMTP user
     */
    const SMTP_USER = 'contact@thinkvp.com.au';

    /**
     *  SMTP password
     */
    const SMTP_PASSWORD = 'HQQtMLXEqN3n';

    /**
     *   Developer email
     */
    const DEV_EMAIL = 'simon.stompa@gmail.com';

    /**
     *   Path to logo image
     */
    const LOGO_PATH = 'https://thinkvp.com.au/portal/uploads/company/logo_dark.png';


    /**
     * @return string
     */
    public function getHeader()
    {
        $list = "";
        $imgPath = self::LOGO_PATH;

        $list .= "<html lang='en'>";
        $list .= "<body>";

        $list .= "<table>";
        $list .= "<tr>";
        $list .= "<td style='text-align: center'><img alt='logo' src='$imgPath'></td>";
        $list .= "</tr>";

        return $list;
    }

    /**
     * @return string
     */
    public function getFooter()
    {
        $list = "";

        $list .= "</table>";
        $list .= "</body>";
        $list .= "</html>";

        return $list;
    }


    /**
     * @param $recipients
     * @param $subject
     * @param $body
     * @param null $attachment
     * @param bool $testmode
     * @return bool
     * @throws Exception
     */
    public function sendEmail($recipients, $subject, $body, $attachment = null, $testmode = false)
    {
        if (count($recipients) > 0) {
            $mail = new PHPMailer();
            $mail->isSMTP();
            $mail->SMTPDebug = self::SMTP_DEBUG;
            $mail->SMTPSecure = 'ssl';
            $mail->SMTPAuth = self::SMTP_AUTH;
            $mail->Host = self::SMTP_SERVER;
            $mail->Port = self::SMTP_PORT;
            $mail->Username = self::SMTP_USER;
            $mail->Password = self::SMTP_PASSWORD;
            $mail->SetFrom(self::SMTP_USER, "Think Video Production | CRM");
            $mail->AddBCC(self::DEV_EMAIL, "Simon Woolnough");
            if ($testmode) {
                $mail->addAddress(self::DEV_EMAIL);
            } else {
                foreach ($recipients as $recipient) {
                    $mail->addAddress($recipient);
                }
            }
            $mail->Subject = $subject;
            $mail->msgHTML($body);
            if ($attachment != null) {
                // To-do we need to add code to process attachments
            }
            if (!$mail->Send()) {
                $status = false;
                var_dump($mail);
            } else {
                echo "<br>Email is sent to these recipients:<pre>";
                print_r($recipients);
                echo "</pre><br>";
                $status = true;
            }
        } else {
            $status = false;
            echo 'There are no any recipients specified ...';
        }
        return $status;
    }


    /**
     * @return bool
     * @throws Exception
     */
    public function sendTestEmail()
    {
        $list = "";
        $recipients = ['dev@thinkvp.com.au', 'simon@thinkvp.com.au', self::DEV_EMAIL];
        $subject = 'Think Video Production - Test Email';
        $list .= $this->getHeader();
        $list .= "This is content of test email ..";
        $list .= $this->getFooter();
        $status = $this->sendEmail($recipients, $subject, $list);
        return $status;
    }


}