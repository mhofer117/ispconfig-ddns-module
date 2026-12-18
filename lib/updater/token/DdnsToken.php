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

    function __construct(app $ispconfig, string $remote_ip, ?string $requestToken, DdnsResponseWriter $response_writer, ?string $requestZone = null)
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
        $requestZone = $requestZone !== null ? strtolower(rtrim(trim($requestZone), '.')) : null;

        // Backward compatibility: existing installations store the 48-character token directly.
        $token = $this->_ispconfig->db->queryOneRecord(
            "SELECT * FROM ddns_token WHERE active = 'Y' AND token=? AND server_id=?",
            $requestToken,
            $server_id
        );

        // A zone hint is also checked against the token's allowed zones, not only for SQL narrowing.
        if ($token !== null && $requestZone !== null
            && !$this->zoneAllowed((string)($token['allowed_zones'] ?? ''), $requestZone)) {
            $token = null;
        }

        // Hashed tokens cannot be queried directly. Load only active server tokens for the requested zone.
        if ($token === null) {
            $sql = "SELECT * FROM ddns_token WHERE active = 'Y' AND server_id=?";
            $params = array($server_id);

            if ($requestZone !== null) {
                $zoneVariants = array($requestZone, $requestZone . '.');
                $zoneConditions = array();
                foreach ($zoneVariants as $zoneVariant) {
                    $zoneConditions[] = "CONCAT(',', REPLACE(allowed_zones, ' ', ''), ',') LIKE CONCAT('%,', ?, ',%')";
                    $params[] = $zoneVariant;
                }
                $sql .= ' AND (' . implode(' OR ', $zoneConditions) . ')';
            }

            $tokens = call_user_func_array(
                array($this->_ispconfig->db, 'queryAllRecords'),
                array_merge(array($sql), $params)
            );
            if (is_array($tokens)) {
                foreach ($tokens as $candidate) {
                    if ($requestZone !== null
                        && !$this->zoneAllowed((string)($candidate['allowed_zones'] ?? ''), $requestZone)) {
                        continue;
                    }
                    if (isset($candidate['token']) && $this->cryptcheck($requestToken, (string)$candidate['token'])) {
                        $token = $candidate;
                        break;
                    }
                }
            }
        }
        if ($token == null) {
            $this->_ispconfig->auth_log('Failed DDNS token authentication from ' . $remote_ip . ' at ' . date('Y-m-d H:i:s'));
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
                $group = $this->_ispconfig->db->queryOneRecord("SELECT client_id FROM sys_group WHERE groupid = ?", $group_id);
                if (is_array($group)) {
                    $client_id = intval($group['client_id']);
                    $user = $this->_ispconfig->db->queryOneRecord("SELECT username, language FROM sys_user WHERE client_id = ? LIMIT 1", $client_id);
                }
            } else if ($user_id !== 0) {
                $user = $this->_ispconfig->db->queryOneRecord("SELECT username, language FROM sys_user WHERE userid = ?", $user_id);
            }

            $this->_ispconfig->auth_log('Successful DDNS token authentication for user \'' . $user['username'] . '\' with token ID ' . intval($token['id']) . ' from ' . $remote_ip . ' at ' . date('Y-m-d H:i:s'));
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
        $_SESSION['s']['user'] = array('username' => $user['username']);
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


    /**
     * Verify both legacy plaintext and hashed DDNS tokens.
     * Supports password_hash/password_verify, $1/$5/$6 crypt hashes,
     * and legacy 32-character MD5 hashes.
     */
    private function cryptcheck(string $password, string $dbhash): bool
    {
        $password = stripslashes($password);
        $dbhash = stripslashes($dbhash);

        if ($dbhash === '') {
            return false;
        }

        // Exact match preserves compatibility with existing plaintext 48-character tokens.
        if (preg_match('/^[0-9a-f]{48}$/D', $dbhash) === 1) {
            return hash_equals($dbhash, $password);
        }

        // Modern PHP password hashes: bcrypt and argon2.
        if (in_array(substr($dbhash, 0, 4), ['$2y$', '$2b$', '$2a$', '$arg'], true)
            || substr($dbhash, 0, 3) === '$2$') {
            return password_verify($password, $dbhash);
        }

        if (substr($dbhash, 0, 3) === '$1$'
            || substr($dbhash, 0, 3) === '$5$'
            || substr($dbhash, 0, 3) === '$6$'
            || strlen($dbhash) === 13) {
            $calculated = crypt($password, $dbhash);
            return is_string($calculated) && hash_equals($dbhash, $calculated);
        }

        if (strlen($dbhash) === 32) {
            return hash_equals($dbhash, md5($password));
        }

        return false;
    }

    private function zoneAllowed(string $allowedZones, string $requestZone): bool
    {
        $requestZone = strtolower(rtrim(trim($requestZone), '.'));

        foreach (array_filter(array_map('trim', explode(',', $allowedZones))) as $allowedZone) {
            $allowedZone = strtolower(rtrim(trim($allowedZone), '.'));
            if ($allowedZone !== '' && $allowedZone === $requestZone) {
                return true;
            }
        }

        return false;
    }
}

?>
