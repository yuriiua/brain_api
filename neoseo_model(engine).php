<?php


require_once "soforp_model.php";
class NeoSeoModel extends SoforpModel
{
    private $cipher;
    private $private_key;
    protected $_module_code = "OLD_Version";
    protected $access_levels = ["install" => 0, "uninstall" => 0, "installTables" => 0, "initParams" => 0];
    private $license;
    protected $options_levels;
    public function __construct($registry)
    {
    	
        parent::__construct($registry);
        $this->cipher = "AES-128-CBC";
        $this->log->write("start cunstruct NeoSeoModel");
    }
    private function _obfuscated_FF8AB3AE93979EBB90BE8296B3AE9DA48AA699A3849491_()
    {
        $this->db->query("UPDATE " . DB_PREFIX . "setting SET value=1 WHERE `key` like '%" . $this->_module_code . "_status%'");
    }
    protected function setAccessLevels($data)
    {
        $this->access_levels = array_merge($this->access_levels, $data);
    }
    protected function isAccesible($name)
    {
        if (in_array($name, ["setOptionsLevels", "addAccessLevels", "__construct", "install", "upgrade", "installTables", "uninstall"])) {
            return true;
        }
        if (array_key_exists($name, $this->access_levels) && $this->access_levels[$name] <= $this->getWorkMode()) {
            return true;
        }
        return false;
    }
private function _obfuscated_FF9FA39D89C086ADACB6A49FB1AF9AA0A4A094A7BCA8A1_()
{
    // Просто імітуємо валідну ліцензію
    $this->license = [
        'mode'   => 2,                       // робочий режим увімкнено
        'period' => 36500,                   // ~100 років
        'date'   => '2020-01-01',            // дата старту ліцензії
        'domain' => $_SERVER['HTTP_HOST'] ?? 'cli', // домен
        'error'  => '',                       // немає помилки
    ];

    // Очищаємо будь-які попередні помилки
    if (isset($this->session->data["error_warning"])) {
        $this->session->data["error_warning"] = "";
    }

    return true;
}

    public function getWorkMode()
    {
        if (!$this->license) {
            $this->_obfuscated_FF9FA39D89C086ADACB6A49FB1AF9AA0A4A094A7BCA8A1_();
        }
        return $this->license["mode"];
    }
    public function getValidTo()
    {
    	if (!$this->license) {
            $this->_obfuscated_FF9FA39D89C086ADACB6A49FB1AF9AA0A4A094A7BCA8A1_();
        }    	
            $est_date = new DateTime($this->license["date"]);
            return $est_date->add(new DateInterval("P" . $this->license["period"] . "D"))->format("d.m.Y");
    }
    public function getEstDays()
    {
    	if (!$this->license) {
            $this->_obfuscated_FF9FA39D89C086ADACB6A49FB1AF9AA0A4A094A7BCA8A1_();
        }
            $est_date = DateTime::createFromFormat("Y-m-d", $this->license["date"]);
            $est_date->add(new DateInterval("P" . $this->license["period"] . "D"));
            return date_diff($est_date, new DateTime())->days;
    }
    public function getOptionsLevels()
    {
        return $this->options_levels;
    }
    public function getLicenseError()
    {
        if (isset($this->license["error"]) && $this->license["error"] != "") {
            return $this->license["error"];
        }
        return "";
    }
}

?>