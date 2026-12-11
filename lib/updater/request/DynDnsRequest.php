<?php
require_once(dirname(__FILE__) . '/DdnsRequest.php');

class DynDnsRequest extends DdnsRequest
{
    /** @var string $_hostname */
    protected $_hostname;

    function __construct($hostname)
    {
        $this->_hostname = is_string($hostname) ? $hostname : null;
        $this->setData(isset($_GET['myip']) && is_string($_GET['myip']) ? $_GET['myip'] : null);
        $this->setAction('update');
    }

    public function autoSetMissingInput(DdnsToken $token, string $remote_ip): void
    {
        if ($this->_hostname !== null) {
            parent::match_from_hostname($this->_hostname, $token);
        }

        if ($this->getData() === null) {
            $this->setData($remote_ip);
        }

        if ($this->getData() !== null && filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $this->setRecordType('A');
        } else if ($this->getData() !== null && filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $this->setRecordType('AAAA');
        }
    }

    public function validate(DdnsToken $token, DdnsResponseWriter $response_writer, app $app): void
    {
        if ($this->_hostname === null) {
            $response_writer->missingInput($this);
            exit;
        }
        if ($this->getZone() === null || $this->getRecord() === null) {
            $response_writer->dnsNotFound($this->_hostname);
            exit;
        } else if ($this->getRecordType() !== 'A' && $this->getRecordType() !== 'AAAA') {
            $response_writer->invalidIpAddress($this->getData());
            exit;
        }
        parent::validate($token, $response_writer, $app);
    }
}

?>
