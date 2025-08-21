<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '/home/thinkvpc/public_html/portal/crons/classes/Mailer.php';
require_once '/home/thinkvpc/public_html/portal/crons/classes/Database.php';


/**
 * Class Reminder
 */
class Reminder
{
    /**
     * @var Database
     */
    public $db;

    /**
     * @var Mailer
     */
    public $mailer;

    /**
     *   CRM custom field related to task start time
     */
    const START_TIME_FIELD = 2;

    /**
     *  CRM custom field related to task finish time
     */
    const FINISH_TIME_FIELD = 3;

    /**
     *  CRM custom field related to task location
     */
    const LOCATION_FIELD = 4;

    /**
     *  CRM custom field related to task reminder settings
     */
    const REMINDER_FIELD = 5;


    /**
     *   48h before task event
     */
    const INTERVAL = 172800;

    /**
     * Reminder constructor.
     */
    public function __construct()
    {
        $this->db = new Database();
        $this->mailer = new Mailer();
    }

    /**
     *
     */
    public function testEmailDelivery()
    {
        try {
            $this->mailer->sendTestEmail();
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @param $search
     * @param $replace
     * @return string
     */
    public function getEmployeeMessage($search, $replace)
    {
        $list = "";
        $template = "Hi {staff_firstname},<br><br>
                    
                    This is an automated email from {companyname}. <br><br>
                    
                    We just wanted to remind you that the task <span style='font-weight: bold;'>{task_name}</span> is happening soon! <br><br>
                    
                    <span style='font-weight: bold;'>Location: </span> {task_location} <br>
                    <span style='font-weight: bold;'>Date: </span> {task_date} <br>
                    <span style='font-weight: bold;'>Start Time: </span> {task_time_start} <br>
                    <span style='font-weight: bold;'>Finish Time: </span> {task_time_finished} <br>
                    <span style='font-weight: bold;'>Description: </span> {task_description} <br><br>
                    
                    Please note the Finish Time may be approximate. <br><br>
                    
                    You can view the task on the following link: {task_name} <br><br>                 
                    
                    {email_signature}";

        $list .= $this->mailer->getHeader();
        $list .= str_replace($search, $replace, $template);
        $list .= $this->mailer->getFooter();

        return $list;
    }

    /**
     * @param $search
     * @param $replace
     * @return string
     */
    public function getClientMessage($search, $replace)
    {
        $list = "";
        $template = "Hi {contact_firstname},<br><br>
                    
                    This is an automated email from {companyname}. <br>
                    
                    We just wanted to remind you that the task <span style='font-weight: bold;'>{task_name}</span> is happening soon! <br><br>
                    
                    <span style='font-weight: bold;'>Location: </span> {task_location} <br>
                    <span style='font-weight: bold;'>Date: </span> {task_date} <br>
                    <span style='font-weight: bold;'>Start Time: </span> {task_time_start} <br><br>
                    
                    Please be aware that the listed Start Time is when we will arrive at the location and it can take 30 minutes to setup equipment prior to commencing filming.<br><br>
                    
                    Note: The booking is already confirmed and no action is required on your behalf. However, if you have any questions please do not hesitate to get in touch.<br><br>
                    
                    {email_signature}";

        $list .= $this->mailer->getHeader();
        $list .= str_replace($search, $replace, $template);
        $list .= $this->mailer->getFooter();

        return $list;
    }


    /**
     * @param $recipients
     * @param $subject
     * @param $content
     */
    public function sendNotification($recipients, $subject, $content, $attachment = null, $testmode = false)
    {
        try {
            $this->mailer->sendEmail($recipients, $subject, $content, null, $testmode);
        } catch (Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }
    }

    /**
     * @param $id
     * @param $field
     * @return |null
     */
    public function getTaskCustomFieldValue($id, $field)
    {
        $item = null;
        $query = "select * from tblcustomfieldsvalues 
        where fieldto='tasks' and  
        fieldid=$field and relid=$id";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $item = $row['value'];
            }
        }
        return $item;
    }

    /**
     * @param $id
     */
    public function setTaskProcessed($id)
    {
        $query = "update tbltasks set sent=1 where id=$id";
        $this->db->query($query);
    }

    /**
     * @param $id
     * @return stdClass
     */
    public function getStaffDetails($id)
    {
        $query = "select * from tblstaff where staffid=$id";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            $staff = new stdClass();
            foreach ($row as $key => $value) {
                $staff->$key = $value;
            }
        }
        return $staff;
    }

    /**
     * @param $projectId
     * @return array
     */
    public function getProjectMembers($projectId)
    {
        $users = [];
        $query = "select * from tblproject_members where project_id=$projectId";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $users[] = $this->getStaffDetails($row['staff_id']);
            }
        }
        return $users;
    }

    /**
     * @param $clientId
     * @return array
     */
    public function getProjectClients($clientId)
    {
        $users = [];
        $query = "select * from tblcontacts where userid=$clientId and task_emails=1";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $user = new stdClass();
                foreach ($row as $key => $value) {
                    $user->$key = $value;
                }
                $users[] = $user;
            }
        }
        return $users;
    }

    /**
     * @param $projectId
     * @return stdClass
     */
    public function getProjectDetails($projectId)
    {
        $query = "select * from tblprojects where id=$projectId";
        $result = $this->db->query($query);
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            $project = new stdClass();
            foreach ($row as $key => $value) {
                $project->$key = $value;
            }
        }
        $project->staff = $this->getProjectMembers($projectId);
        $project->clients = $this->getProjectClients($project->clientid);
        return $project;
    }


    /**
     * @param $startDate
     * @return float|int
     */
    public function getTaskEventInterval($startDate)
    {
        $now = time();
        $interval = (strtotime($startDate) - $now);
        return $interval;
    }

    /**
     * @param $oldDate
     * @return false|string
     */
    public function prepareDate($oldDate)
    {
        $timestamp = strtotime($oldDate);
        $newDate = date("d-m-Y", $timestamp);
        return $newDate;
    }

    /**
     * @param $id
     * @return array
     */
    public function getTaskAssignedStaff($id)
    {
        $users = [];
        $query = "select * from tbltask_assigned where taskid=$id";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_OBJ)) {
                $users[] = $this->getStaffDetails($row->staffid);
            }
        }
        return $users;
    }

    /**
     *
     */
    public function getTasksList()
    {
        $query = "select * from tbltasks where rel_type='project' and sent=0 and datefinished is null";
        $num = $this->db->numrows($query);
        if ($num > 0) {
            $result = $this->db->query($query);
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $id = $row['id'];
                $reminder = $this->getTaskCustomFieldValue($id, self::REMINDER_FIELD);
                $startDate = $this->getTaskCustomFieldValue($id, self::START_TIME_FIELD);
                if ($reminder != 'Not Required' && $startDate != null) {
                    $project = $this->getProjectDetails($row['rel_id']);
                    $project->taskId = $id;
                    $project->taskDate = $row['startdate'];
                    $project->taskStart = $startDate;
                    $project->taskName = $row['name'];
                    $project->taskLocation = $this->getTaskCustomFieldValue($id, self::LOCATION_FIELD);
                    $project->taskFinish = $this->getTaskCustomFieldValue($id, self::FINISH_TIME_FIELD);
                    $project->taskDescription = $row['description'];
                    $taskDate = $this->prepareDate($project->taskDate);
                    $interval = $this->getTaskEventInterval($project->taskDate);
                    $hours = trim(str_replace('hours', '', $reminder));
                    $totalSec = $hours * 3600;
                    if ($interval > 0 && $interval <= $totalSec) {
                        echo "Task $project->taskName with id=$id should be sent to customer ... \n";
                        $taskStaff = $this->getTaskAssignedStaff($id);
                        if (count($taskStaff) > 0) {
                            foreach ($taskStaff as $user) {
                                $search = [
                                    '{staff_firstname}',
                                    '{staff_lastname}',
                                    '{companyname}',
                                    '{task_name}',
                                    '{task_location}',
                                    '{task_date}',
                                    '{task_time_start}',
                                    '{task_time_finished}',
                                    '{task_description}',
                                    '{email_signature}'
                                ];
                                $replace = [
                                    $user->firstname,
                                    $user->lastname,
                                    'Think Video Production',
                                    "<a href='https://thinkvp.com.au/portal/admin/tasks' target='_blank'>$project->taskName</a>",
                                    $project->taskLocation,
                                    $taskDate,
                                    $project->taskStart,
                                    $project->taskFinish,
                                    $project->taskDescription,
                                    'Think Video Production Team'
                                ];
                                $subject = "Reminder - $project->taskName";
                                $recipients = array($user->email);
                                $content = $this->getEmployeeMessage($search, $replace);
                                $this->sendNotification($recipients, $subject, $content, null, false);
                            }
                        }
                        if (count($project->clients) > 0) {
                            foreach ($project->clients as $user) {
                                $search = [
                                    '{contact_firstname}',
                                    '{contact_lastname}',
                                    '{companyname}',
                                    '{task_name}',
                                    '{task_location}',
                                    '{task_date}',
                                    '{task_time_start}',
                                    '{email_signature}'
                                ];

                                $replace = [
                                    $user->firstname,
                                    $user->lastname,
                                    'Think Video Production',
                                    $project->taskName,
                                    $project->taskLocation,
                                    $taskDate,
                                    $project->taskStart,
                                    'Think Video Production Team'
                                ];
                                $recipients = array($user->email);
                                $subject = "Reminder of your booking on $taskDate $project->taskStart with Think Video Production";
                                $content = $this->getClientMessage($search, $replace);
                                $this->sendNotification($recipients, $subject, $content, null, false);
                            }
                        }
                        $this->setTaskProcessed($id);
                    }
                }
            }
        } else {
            echo "There are no proper tasks found ...";
        }
    }


}