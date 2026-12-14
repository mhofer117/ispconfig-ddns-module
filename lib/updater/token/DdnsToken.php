<?php

class DdnsToken
{
    /** @var app $_ispconfig */
    protected $_ispconfig;
    /** @var string[] $_allowed_zones */
    protected $_allowed_zones;
    /** @var string[] $_allowed_record_types */
    protected $_allowed_record_types;
    /** @var string[] $_limit_records */
    protected $_limit_records;

    function __construct(app $ispconfig, string $remote_ip, ?string $requestToken, DdnsResponseWriter $response_writer)
    {
        global $conf;
        $this->_ispconfig = $ispconfig;
        if ($requestToken == null) {
            $response_writer->invalidOrMissingToken();
            exit;
        }

        //* Check if there are already wrong logins
        $request_ip = md5($remote_ip);
        $sql = "SELECT * FROM `attempts_login` WHERE `ip`= ? AND `login_time` > (NOW() - INTERVAL 1 MINUTE) LIMIT 1";
        $alreadyfailed = $this->_ispconfig->db->queryOneRecord($sql, $request_ip);
        $failed_times = is_array($alreadyfailed) ? intval($alreadyfailed['times'] ?? 0) : 0;
        if ($failed_times > 5) {
            $response_writer->tooManyLoginAttempts();
            exit;
        }

        $server_id = intval($conf['server_id'] ?? 0);
        $token = $this->_ispconfig->db->queryOneRecord(
            "SELECT * FROM ddns_token WHERE active = 'Y' AND token=? AND server_id=?",
            $requestToken,
            $server_id
        );
        if ($token == null) {
            if ($failed_times === 0) {
                // Authentication failed the first time
                $sql = "INSERT INTO `attempts_login` (`ip`, `times`, `login_time`) VALUES (?, 1, NOW())";
                $this->_ispconfig->db->query($sql, $request_ip);
            } else {
                //* update times wrong
                $sql = "UPDATE `attempts_login` SET `times`=`times`+1, `login_time`=NOW() WHERE `ip` = ? AND `login_time` < NOW() ORDER BY `login_time` DESC LIMIT 1";
                $this->_ispconfig->db->query($sql, $request_ip);
            }

            $response_writer->invalidOrMissingToken();
            exit;
        } else {
            // Authentication successful, so attempts can be deleted
            $sql = "DELETE FROM `attempts_login` WHERE `ip`=?";
            $this->_ispconfig->db->query($sql, $request_ip);

            $group_id = intval($token['sys_groupid']);
            $user_id = intval($token['sys_userid']);
            $user = null;
            if ($group_id !== 0) {
                $group = $this->_ispconfig->db->queryOneRecord("SELECT * FROM sys_group WHERE groupid = ?", $group_id);
                if (is_array($group)) {
                    $client_id = intval($group['client_id']);
                    $user = $this->_ispconfig->db->queryOneRecord("SELECT * FROM sys_user WHERE client_id = ? LIMIT 1", $client_id);
                }
            } else if ($user_id !== 0) {
                $user = $this->_ispconfig->db->queryOneRecord("SELECT * FROM sys_user WHERE userid = ?", $user_id);
            }
            if (is_array($user)) {
                $this->create_user_session($user);
            }
        }

        $this->_allowed_zones = array_values(array_filter(array_map('trim', explode(',', (string)$token['allowed_zones']))));
        $this->_allowed_record_types = array_values(array_filter(array_map('trim', explode(',', (string)$token['allowed_record_types']))));
        $this->_limit_records = array_values(array_filter(array_map('trim', explode(',', (string)$token['limit_records']))));
    }

    private function create_user_session(array $user)
    {
        $user = $this->_ispconfig->db->toLower($user);
        ini_set('session.use_cookies', '0');
        $_SESSION = array();
        $_SESSION['s']['user'] = $user;
        $_SESSION['s']['language'] = $this->_ispconfig->functions->check_language($user['language']);
    }

    public function getAllowedZones(): array
    {
        return $this->_allowed_zones;
    }

    public function getAllowedRecordTypes(): array
    {
        return $this->_allowed_record_types;
    }

    public function getLimitRecords(): array
    {
        return $this->_limit_records;
    }
}

?>
