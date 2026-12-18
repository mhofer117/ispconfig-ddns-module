<?php
require_once(dirname(__FILE__) . '/DdnsRequest.php');

class DefaultDdnsRequest extends DdnsRequest
{
    private function getParam(string $name)
    {
        $value = isset($_GET[$name]) ? $_GET[$name] : (isset($_POST[$name]) ? $_POST[$name] : null);
        return is_string($value) ? $value : null;
    }

    function __construct()
    {
        $zone = $this->getParam('zone');
        if ($zone !== null) {
            $zone = rtrim($zone, '.') . '.';
            $this->setZone($zone);
        }
        $this->setRecord($this->getParam('record'));
        $this->setRecordType($this->getParam('type'));
        $this->setData($this->getParam('data'));
        $this->setAction($this->getParam('action'));
    }

    public function autoSetMissingInput(DdnsToken $token, string $remote_ip): void
    {
        if ($this->getZone() === null && $this->getRecord() !== null && $this->getRecord() !== '') {
            parent::match_from_hostname($this->getRecord(), $token);
        }

        if ($this->getZone() === null && count($token->getAllowedZones()) === 1) {
            $this->setZone($token->getAllowedZones()[0]);
        }
        if ($this->getRecord() === null && count($token->getLimitRecords()) === 1) {
            $this->setRecord($token->getLimitRecords()[0]);
        } else if ($this->getRecord() === null && count($token->getLimitRecords()) === 0) {
            $this->setRecord('');
        }

        if ($this->getRecordType() === null && count($token->getAllowedRecordTypes()) === 1) {
            $this->setRecordType($token->getAllowedRecordTypes()[0]);
        }

        if ($this->getData() === null && ($this->getRecordType() === null || $this->getRecordType() === 'A' || $this->getRecordType() === 'AAAA')) {
            $this->setData($remote_ip);
            if ($this->getRecordType() === null && filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $this->setRecordType('A');
            } else if ($this->getRecordType() === null && filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $this->setRecordType('AAAA');
            }
        }

        if ($this->getAction() === null) {
            switch ($_SERVER['REQUEST_METHOD'] ?? 'GET') {
                case 'DELETE':
                    $this->setAction('delete');
                    break;
                case 'POST':
                    $this->setAction('add');
                    break;
                default:
                    $this->setAction('update');
            }
        }
    }
}
?>
