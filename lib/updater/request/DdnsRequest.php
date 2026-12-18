<?php

abstract class DdnsRequest
{

    /** @var string $_zone */
    protected $_zone;
    /** @var string $_record */
    protected $_record;
    /** @var string $_record_type */
    protected $_record_type;
    /** @var string $_data */
    protected $_data;
    /** @var string $_action */
    protected $_action; // 'add', 'update' or 'delete'

    public function setZone($zone): void
    {
        $this->_zone = $zone;
    }

    public function getZone(): ?string
    {
        return $this->_zone;
    }

    public function setRecord($record): void
    {
        $this->_record = $record;
    }

    public function getRecord(): ?string
    {
        return $this->_record;
    }

    public function setRecordType($record_type): void
    {
        $this->_record_type = $record_type;
    }

    public function getRecordType(): ?string
    {
        return $this->_record_type;
    }

    public function setData($data): void
    {
        $this->_data = $data;
    }

    public function getData(): ?string
    {
        return $this->_data;
    }

    public function setAction($action): void
    {
        if (in_array($action, array('add', 'delete', 'update'), true)) {
            $this->_action = $action;
        }
    }

    public function getAction(): ?string
    {
        return $this->_action;
    }

    abstract public function autoSetMissingInput(DdnsToken $token, string $remote_ip): void;

    // Match zone and record from a hostname using DNS label boundaries.
    protected function match_from_hostname(string $hostname, DdnsToken $token): void
    {
        $hostname = strtolower(rtrim($hostname, '.'));

        $matching_zones = [];
        foreach ($token->getAllowedZones() as $allowed_zone) {
            $zone = strtolower(rtrim($allowed_zone, '.'));
            if ($hostname === $zone || substr($hostname, -(strlen($zone) + 1)) === '.' . $zone) {
                $matching_zones[] = $zone;
            }
        }
        if (empty($matching_zones)) {
            return;
        }

        $closest_match = '';
        foreach ($matching_zones as $matching_zone) {
            if (strlen($matching_zone) > strlen($closest_match)) {
                $closest_match = $matching_zone;
            }
        }
        $this->setZone($closest_match . '.');

        $zone_length = strlen($closest_match);
        if ($hostname === $closest_match) {
            if (count($token->getLimitRecords()) === 0) {
                $this->setRecord('');
            }
        } else if ($zone_length < strlen($hostname)) {
            $record = substr($hostname, 0, - $zone_length - 1);
            $this->setRecord($record);
        }
    }

    public function validate(DdnsToken $token, DdnsResponseWriter $response_writer, app $app): void
    {
        if ($this->getZone() !== null) {
            $zone = rtrim((string)$this->getZone(), '.') . '.';
            $this->setZone($zone);
        }

        if ($this->getRecord() !== null) {
            $record = (string)$this->getRecord();
            $record = $record === '' ? '' : strtolower($app->functions->idn_encode($record));
            $this->setRecord($record);
        }

        $allowed_zones = [];
        foreach ($token->getAllowedZones() as $allowed_zone) {
            $allowed_zones[] = rtrim($allowed_zone, '.') . '.';
        }

        if ($this->getZone() !== null && !in_array($this->getZone(), $allowed_zones, true)) {
            $response_writer->forbidden("zone {$this->getZone()}");
            exit;
        }

        if ($this->getRecord() !== null && count($token->getLimitRecords()) !== 0 && !in_array($this->getRecord(), $token->getLimitRecords(), true)) {
            $response_writer->forbidden("record {$this->getRecord()}");
            exit;
        }

        if ($this->getRecord() !== null) {
            $record = (string)$this->getRecord();
            if ($record !== '' && (strlen($record) > 253 || preg_match('/[\x00-\x20\x7f\/\\]/', $record))) {
                $response_writer->forbidden('invalid record name');
                exit;
            }
        }

        if ($this->getRecordType() !== null && !in_array($this->getRecordType(), $token->getAllowedRecordTypes(), true)) {
            $response_writer->forbidden("record type {$this->getRecordType()}");
            exit;
        }

        if ($this->getZone() === null || $this->getRecord() === null || $this->getRecordType() === null || $this->getData() === null) {
            $response_writer->missingInput($this);
            exit;
        }

        if ($this->getRecordType() === 'A') {
            $ip = filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
            if (!$ip) {
                $response_writer->invalidIpAddress($this->getData());
                exit;
            }
            $this->setData($ip);
        } else if ($this->getRecordType() === 'AAAA') {
            $ip = filter_var($this->getData(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            if (!$ip) {
                $response_writer->invalidIpAddress($this->getData());
                exit;
            }
            $this->setData($ip);
        } else if ($this->getRecordType() === 'TXT') {
            $data = (string)$this->getData();
            if ($data === '') {
                $response_writer->missingInput($this);
                exit;
            } else if (strlen($data) > 255) {
                $response_writer->invalidData("maximum 255 characters");
                exit;
            } else if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $data)) {
                $response_writer->invalidData("control characters are not allowed");
                exit;
            }

            if ($this->getAction() === 'update') {
                $response_writer->forbidden("TXT update");
                exit;
            }
        } else {
            $response_writer->forbidden('record type ' . $this->getRecordType());
            exit;
        }
    }
}

?>
