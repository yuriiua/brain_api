<?php

require_once DIR_SYSTEM . "/engine/soforp_model.php";
class ModelToolNeoseoBrainApi extends SoforpModel
{
    private $login = "";
    private $passwrod = "";
    private $hasManufacturerName = false;
    private $hasManufacturerDescription = false;
    private $hasManufacturerDescriptionName = false;
    private $sid = "";
    protected $options_levels;
    private $languages = [];
    private $default_language_code;
    private $default_language_id;
    private $categories_parents = [];
    protected static int $brainRequestCount = 0;
	protected static float $brainWindowStart = 0.0;
	protected int $brainMaxRequestsPerWindow = 20; // скільки запитів
	protected int $brainWindowSeconds = 1;         // за який час (сек)
	protected int $brainSleepMicroseconds = 300000; // базова пауза 300мс
    private $hasCategoryPath = false;
    private $_debug = true;
    private $brain_categories = [];
    private $parent_categories = [];
    private $virtual_categories = [];
    private $price_only = false;
    private $hasOcFilter;
    private $hasNeoSeoFilter;
    private $hasMetaH1;
    private $brain_languages = ["ru", "ua"];
    private $brain_languages_alias = ["ru-ru" => "ru", "uk-ua" => "ua"];
    private $field_lookup_product_image_code = "sku";
    private $add_product_images = false;
    private $update_product_images = false;
    private $separate_product_image_folders = false;
    private $skip_update_isset_product_image = false;
    private $name_product_image = "name";
    private $subdir_product_image = "";
    private $imageSubDir = "catalog/";
    private $main_category = false;
    const URL = "http://api.brain.com.ua/";
    const LIMIT = 100;
    const DEFAULT_BRAIN_LANGUAGE = "ua";
    public function __construct($registry)
    {
        parent::__construct($registry);
        
        $this->_moduleName = "NeoSeo Brain API";
        $this->_moduleSysName = "neoseo_brainapi";
        $this->_module_code = "neoseo_brainapi";
        $this->_logFile = "neoseo_brainapi.log";
        $this->debug = $this->config->get("neoseo_brainapi_debug");
        
        $this->login = $this->config->get("neoseo_brainapi_username");
        $this->password = $this->config->get("neoseo_brainapi_password");
        if (in_array($this->config->get("config_language"), $this->brain_languages)) {
            $this->default_language_code = $this->config->get("config_language");
        } else if (isset($this->brain_languages_alias[$this->config->get("config_language")])) {
            $this->default_language_code = $this->brain_languages_alias[$this->config->get("config_language")];
        } else {
            $this->default_language_code = "ua";
        }
        $this->default_language_id = (int) $this->config->get("config_language_id");
        $this->field_lookup_product_image_code = $this->config->get("neoseo_brainapi_lookup_product_image_code") ? trim($this->config->get("neoseo_brainapi_lookup_product_image_code")) : "sku";
        $this->add_product_images = $this->config->get("neoseo_brainapi_add_product_images");
        $this->update_product_images = $this->config->get("neoseo_brainapi_update_product_images");
        $this->separate_product_image_folders = $this->config->get("neoseo_brainapi_separate_product_image_folders");
        $this->skip_update_isset_product_image = $this->config->get("neoseo_brainapi_skip_update_isset_product_image");
        $this->name_product_image = $this->config->get("neoseo_brainapi_name_product_image");
        $this->subdir_product_image = $this->config->get("neoseo_brainapi_subdir_product_image");
        $this->load->model("localisation/language");
        $languages = $this->model_localisation_language->getLanguages();
        foreach ($languages as $language) {
            $this->languages[$language["code"]] = $language["language_id"];
        }
        // category_path
		$sql = "SHOW TABLES LIKE '" . DB_PREFIX . "category_path'";

		$query = $this->query($sql);

		$this->hasCategoryPath = ($query && $query->num_rows > 0);


		// ocfilter_option
		$sql = "SHOW TABLES LIKE '" . DB_PREFIX . "ocfilter_option'";

		$query = $this->query($sql);

		$this->hasOcFilter = ($query && $query->num_rows > 0);


		// neoseo filter_option
		$sql = "SHOW TABLES LIKE '" . DB_PREFIX . "filter_option'";

		$query = $this->query($sql);

		$this->hasNeoSeoFilter = ($query && $query->num_rows > 0);


		// manufacturer.name
		$sql = "SHOW COLUMNS FROM `" . DB_PREFIX . "manufacturer` LIKE 'name'";

		$query = $this->query($sql);

		$this->hasManufacturerName = ($query && $query->num_rows > 0);


		// manufacturer_description table
		$sql = "SHOW TABLES LIKE '" . DB_PREFIX . "manufacturer_description'";

		$query = $this->query($sql);

		$this->hasManufacturerDescription = ($query && $query->num_rows > 0);


		// category_description.meta_h1
		$sql = "SHOW COLUMNS FROM `" . DB_PREFIX . "category_description` LIKE 'meta_h1'";

		$query = $this->query($sql);

		$this->hasMetaH1 = ($query && $query->num_rows > 0);


		// manufacturer_description.name (conditional)
		if ($this->hasManufacturerDescription) {
		    $sql = "SHOW COLUMNS FROM `" . DB_PREFIX . "manufacturer_description` LIKE 'name'";
		    
		    $query = $this->query($sql);
		    
		    $this->hasManufacturerDescriptionName = ($query && $query->num_rows > 0);
		    
		}

		// product_to_category.main_category
		$sql = "SHOW COLUMNS FROM `" . DB_PREFIX . "product_to_category` LIKE 'main_category'";

		$query = $this->query($sql);

		$this->main_category = ($query && $query->num_rows > 0);


    }
    
    public function auth()
    {
		
        if ($this->sid) {
        	$this->debugLog("sid  ".$this->sid);
            return $this->sid;
        }
        $auth_details = ["login" => $this->login, "password" => md5($this->password)];
        $url = "http://api.brain.com.ua/auth";
        $curl_options = [CURLOPT_POST => true, CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => http_build_query($auth_details, "", "&")];
        $ch = curl_init();
        curl_setopt_array($ch, $curl_options);
        $request = curl_exec($ch);
        curl_close($ch);
        if (!$request) {
            $this->debugLog("auth request failed");
            return false;
        }
        $json_request = json_decode($request, true);
        if (!$json_request) {
            $this->debugLog("auth decode failed: " . $request);
            return false;
        }
        if (!isset($json_request["result"]) || !$json_request["result"]) {
            $this->debugLog("auth failed");
            return false;
        }
        $this->sid = $json_request["result"];
        $this->debugLog("auth complete");
        return $this->sid;
    }
    
    private function _get($path, $params = [])
    {

	    // throttle ДО запиту
	    $this->throttleBrainApi();

        $this->query("SET NAMES utf8");
        $action = "get";
        $params_string = "&" . http_build_query($params);
        $url = "http://api.brain.com.ua/" . $path;
		$this->debugLog(
		    "BrainAPI request #" . self::$brainRequestCount . ": " . $url . "?" . $params_string
		);
        $c = curl_init();
        if ($action == "post") {
            curl_setopt($c, CURLOPT_URL, $url);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($c, CURLOPT_POST, true);
            curl_setopt($c, CURLOPT_POSTFIELDS, $params_string);
        } else if ($action == "get") {
            curl_setopt($c, CURLOPT_URL, $url . "?" . $params_string);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
        } else if ($action == "put") {
            curl_setopt($c, CURLOPT_URL, $url);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($c, CURLOPT_CUSTOMREQUEST, "PUT");
            curl_setopt($c, CURLOPT_POSTFIELDS, $params_string);
        } else if ($action == "delete") {
            curl_setopt($c, CURLOPT_URL, $url);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($c, CURLOPT_CUSTOMREQUEST, "DELETE");
            curl_setopt($c, CURLOPT_POSTFIELDS, $params_string);
        }
        $response = curl_exec($c);
        if (strpos($response, "Session identifier") !== false) {
            $this->debugLog("reset BrainAPI auth");
            $this->sid = "";
        }
        $status_code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);
		if ($status_code != 200) {

		    $this->debugLog("BrainAPI http request failed with code " . $status_code . ": " . $url);

		    if ($status_code == 429) {
		        $this->debugLog("[BrainAPI] 429 Too Many Requests → backoff 2s");

		        sleep(2);

		        // скидаємо лічильники, щоб не залипати
		        self::$brainRequestCount = 0;
		        self::$brainWindowStart = microtime(true);
		    }

		    return ["status" => "error", "error_code" => "http:" . $status_code];
		}

        if (!$response) {
            $this->debugLog("BrainAPI request failed: " . $url);
            return ["status" => "error"];
        }
        $decoded = json_decode($response, true);
        if (!$decoded) {
            $this->debugLog("BrainAPI response: " . $response);
            $this->debugLog("BrainAPI decode failed: " . $url);
            return ["status" => "error"];
        }
        if (empty($decoded["status"])) {
            $this->debugLog("BrainAPI response: " . $response);
            if (!isset($decoded["error_code"]) || !isset($decoded["error_message"])) {
                $this->debugLog("BrainAPI Bad response from " . $url . ", reponse: " . $response);
                return ["status" => "error"];
            }
            $this->debugLog("BrainAPI Error " . $decoded["error_code"] . ": " . $decoded["error_message"] . " from " . $url);
            return ["status" => "error"];
        }
        if (!isset($decoded["result"])) {
            $this->debugLog("BrainAPI response: " . $response);
            $this->debugLog("BrainAPI no result: " . print_r($decoded, true));
            return ["status" => "error"];
        }
        return $decoded["result"];
    }
    
    private function get($path, $params = [])
    {

        $timeout = (int) $this->config->get("neoseo_brainapi_connect_timeout");
        $try = 0;
        while ($try <= 20) {
            if (!$this->auth()) {
                $this->debugLog("Авторизация не выполнена");
                return false;
            }
            $response = $this->_get($path . "/" . $this->sid, $params);
            if (isset($response["error_code"]) && $response["error_code"] == "http:503") {
                $this->debugLog("Ошибка 503");
                sleep($timeout);
                $try++;
            } else {
                return $response;
            }
        }
        $this->debugLog("Аварийное завершение синхронизации из-за 503-й ошибки");
        exit;
    }
    
	protected function throttleBrainApi(): void
	{
	    $now = microtime(true);

	    if (self::$brainWindowStart === 0.0) {
	        self::$brainWindowStart = $now;
	    }

	    self::$brainRequestCount++;
	    $elapsed = $now - self::$brainWindowStart;

	    if ($elapsed <= $this->brainWindowSeconds &&
	        self::$brainRequestCount >= $this->brainMaxRequestsPerWindow) {

	        $sleepMicro = max(
	            ($this->brainWindowSeconds - $elapsed) * 1000000,
	            $this->brainBaseSleepMicroseconds
	        );

	        $this->debugLog(sprintf(
	            "[BrainAPI] Throttle: %d requests in %.3fs → sleep %.0f µs",
	            self::$brainRequestCount,
	            $elapsed,
	            $sleepMicro
	        ));

	        usleep((int)$sleepMicro);

	        // reset window
	        self::$brainRequestCount = 0;
	        self::$brainWindowStart = microtime(true);
	    }
	}


    public function safeLanguageCode($language_code = NULL)
    {

        if (!$language_code) {
            $language_code = $this->default_language_code;
        } else if (!in_array($language_code, $this->brain_languages)) {
            $language_cod_search = $language_code;
            $language_code = $this->default_language_code;
            if (isset($this->brain_languages_alias[$language_cod_search])) {
                $language_code = $this->brain_languages_alias[$language_cod_search];
            }
        }
        return $language_code;
    }
    
    private function _getStocks($language_code = NULL)
    {

        $language_code = $this->safeLanguageCode($language_code);
        $result = $this->cache->get("neoseo_brainapi_stocks_" . $language_code);
        if (!$result) {
            $options = ["lang" => $language_code];
            $result = $this->get("stocks", $options);
            $this->cache->set("neoseo_brainapi_stocks_" . $language_code, $result);
        }
        return $result;
    }

    public function getStocks($language_code = NULL)
    {

        $stocks = [];
        $raw_stocks = $this->_getStocks($this->safeLanguageCode($language_code));
        if (!$raw_stocks) {
            return [];
        }
        foreach ($raw_stocks as $stock) {
            if (isset($stock["stockID"])) {
                $stocks[$stock["stockID"]] = $stock["name"];
            }
        }
        unset($raw_stocks);
        return $stocks;
    }

	private function get_raw_categories($language_code = NULL)
	{
	    $language_code = $this->safeLanguageCode($language_code);
	    $cache_key = 'neoseo_brainapi_categories_' . $language_code;
	    $result = $this->cache->get($cache_key);
	    if ($result) {
	        return $result;
	    }
	    $options = ['lang' => $language_code];
	    try {
	        
	        $result = $this->get('categories', $options);
	        
	    } catch (\Throwable $e) {
	        
	        return [];
	    }

	    if (is_array($result)) {
	        $this->cache->set($cache_key, $result);
	        
	    }

	    return $result ?: [];
	}
   
    public function compareCategory($a, $b)
    {

        return strcmp($a["name"], $b["name"]);
    }
    
	public function getCategories($language_code = NULL)
	{
	    
	    $categories = [];
	    $raw_categories = $this->get_raw_categories($this->safeLanguageCode($language_code));
	    if (!$raw_categories || !is_array($raw_categories)) {
	        return [];
	    }
	    
	    foreach ($raw_categories as $category) {
	        if (!isset($category['categoryID'], $category['parentID'], $category['name'])) {
	            
	            continue;
	        }
	        if ($category['categoryID'] == 1) {
	            continue;
	        }

	        $parent = ($category['parentID'] != 1) ? (int)$category['parentID'] : 0;

	        $categories[(int)$category['categoryID']] = [
	            'parent' => $parent,
	            'name'   => $category['name'],
	            'real'   => $category['realcat'] ?? 0
	        ];
	    }

	    unset($raw_categories);

	    

	    $result = [];

	    foreach ($categories as $category_id => $category_data) {

	        $name = $category_data['name'];

	        if (!$category_data['parent']) {
	            $root = $category_id;
	        } else {
	            $root = $category_data['parent'];
	            $guard = 0;

	            while ($root && $guard < 20) {
	                $guard++;

	                if (!isset($categories[$root])) {
	                    
	                    break;
	                }

	                $parent = $categories[$root];
	                $name = $parent['name'] . ' > ' . $name;

	                if (!$parent['parent']) {
	                    break;
	                }

	                $root = $parent['parent'];
	            }

	            if ($guard >= 20) {
	                
	            }
	        }

	        $result[$category_id] = [
	            'name'       => $name,
	            'short_name' => $category_data['name'],
	            'parent'     => $category_data['parent'],
	            'root'       => $root,
	            'real'       => $category_data['real']
	        ];
	    }

	    

	    uasort($result, [$this, 'compareCategory']);

	    

	    return $result;
	}
    
	public function getCategoryLinks(): array
	{
	    $sql = "
	        SELECT brain_category_id, category_id, sync
	        FROM " . DB_PREFIX . "brain_category
	    ";

	    $query = $this->db->query($sql);

	    $map = [];
	    foreach ($query->rows as $row) {
	        $map[(int)$row['brain_category_id']] = [
	            'category_id' => (int)$row['category_id'],
	            'sync'        => (int)$row['sync'],
	        ];
	    }

	    return $map;
	}


	private function ensureBrainCategory(array $data): void
	{
	    $sql = "
	        INSERT INTO " . DB_PREFIX . "brain_category
	        SET
	            brain_category_id = '" . (int)$data['brain_id'] . "',
	            parent_brain_category_id = '" . (int)$data['parent_id'] . "',
	            real_category_id = '" . (int)$data['real'] . "',
	            name = '" . $this->db->escape($data['name']) . "',
	            level = '" . (int)$data['level'] . "',
	            path = '" . $this->db->escape($data['path']) . "',
	            is_virtual = '" . (int)$data['is_virtual'] . "'
	        ON DUPLICATE KEY UPDATE
	            name = VALUES(name),
	            parent_brain_category_id = VALUES(parent_brain_category_id),
	            real_category_id = VALUES(real_category_id),
	            level = VALUES(level),
	            path = VALUES(path),
	            is_virtual = VALUES(is_virtual)
	    ";

	    $this->db->query($sql);
	}

	private function bindCategory(int $brain_id, int $category_id): void
	{
	    $this->db->query("
	        UPDATE " . DB_PREFIX . "brain_category
	        SET category_id = '" . (int)$category_id . "'
	        WHERE brain_category_id = '" . (int)$brain_id . "'
	    ");
	}


	private function addOpencartCategory(string $name, int $parent_id): int
	{
	    // 1. category
	    $this->db->query("
	        INSERT INTO " . DB_PREFIX . "category
	        SET
	            parent_id = '" . (int)$parent_id . "',
	            `top` = '0',
	            `column` = '1',
	            sort_order = '0',
	            status = '1',
	            date_added = NOW(),
	            date_modified = NOW()
	    ");

	    $category_id = $this->db->getLastId();

	    // 2. category_description (усі мови)
	    $languages = $this->db->query("
	        SELECT language_id FROM " . DB_PREFIX . "language
	        WHERE status = 1
	    ")->rows;

	    foreach ($languages as $language) {
	        $this->db->query("
	            INSERT INTO " . DB_PREFIX . "category_description
	            SET
	                category_id = '" . (int)$category_id . "',
	                language_id = '" . (int)$language['language_id'] . "',
	                name = '" . $this->db->escape($name) . "',
	                description = '',
	                meta_title = '" . $this->db->escape($name) . "',
	                meta_description = '',
	                meta_keyword = ''
	        ");
	    }

	    // 3. category_to_store (всі магазини)
	    $stores = $this->db->query("
	        SELECT store_id FROM " . DB_PREFIX . "store
	        UNION SELECT 0 AS store_id
	    ")->rows;

	    foreach ($stores as $store) {
	        $this->db->query("
	            INSERT INTO " . DB_PREFIX . "category_to_store
	            SET
	                category_id = '" . (int)$category_id . "',
	                store_id = '" . (int)$store['store_id'] . "'
	        ");
	    }

	    // 4. category_path (еталонна логіка OpenCart)
	    $level = 0;

	    $query = $this->db->query("
	        SELECT * FROM " . DB_PREFIX . "category_path
	        WHERE category_id = '" . (int)$parent_id . "'
	        ORDER BY level ASC
	    ");

	    foreach ($query->rows as $path) {
	        $this->db->query("
	            INSERT INTO " . DB_PREFIX . "category_path
	            SET
	                category_id = '" . (int)$category_id . "',
	                path_id = '" . (int)$path['path_id'] . "',
	                level = '" . (int)$level . "'
	        ");
	        $level++;
	    }

	    $this->db->query("
	        INSERT INTO " . DB_PREFIX . "category_path
	        SET
	            category_id = '" . (int)$category_id . "',
	            path_id = '" . (int)$category_id . "',
	            level = '" . (int)$level . "'
	    ");

	    // 5. cache
	    $this->cache->delete('category');

	    return $category_id;
	}

    public function updateCategoryLinks($data)
    {

        $sql = "DELETE FROM " . DB_PREFIX . "category_to_brain_category";
        $this->query($sql);
        foreach ($data as $brain_category_id => $category_id) {
            $sql = "INSERT INTO " . DB_PREFIX . "category_to_brain_category SET category_id = '" . (int) $category_id . "', brain_category_id = '" . (int) $brain_category_id . "'";
            $this->query($sql);
        }
    }
	
	public function debugLog($message)
	{	
		//$this->log->write("debuger start");
	    if (!true) {
	        return;
	    }

	    if (is_array($message) || is_object($message)) {
	        $message = print_r($message, true);
	    }

	    $trace  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
	    $caller = $trace[1]['function'] ?? 'global';

	    $log_message  = '[DEBUG] ';
	    $log_message .= '[' . date('Y-m-d H:i:s') . '] ';
	    $log_message .= '[' . $caller . '] ';
	    $log_message .= $message . PHP_EOL;
	    
	    $this->log->write($log_message);

	    //if (!isset($this->_logFile)) {
	    //    $this->_logFile = DIR_LOGS . 'neoseo_brain_api.log';
	    //}

	    //file_put_contents($this->_logFile, $log_message, FILE_APPEND | LOCK_EX);
	}


    private function initCategoryParents($category_id)
    {

        if (isset($this->categories_parents[$category_id])) {
            return NULL;
        }
        $query = $this->query("SELECT parent_id FROM " . DB_PREFIX . "category WHERE category_id = '" . (int) $category_id . "'");
        if (!$query->num_rows || !$query->row["parent_id"]) {
            return NULL;
        }
        $this->categories_parents[$category_id] = $query->row["parent_id"];
        $this->initCategoryParents($query->row["parent_id"]);
    }

    private function getCategoryIdByName($name, $parent_id)
    {

       $sql = "SELECT c.category_id FROM " . DB_PREFIX . "category c
        LEFT JOIN " . DB_PREFIX . "category_description cd USING(category_id)
        WHERE cd.name = '" . $this->db->escape($name) . "'
        AND c.parent_id = '" . (int)$parent_id . "'";
        $query = $this->query($sql);
        if (!$query->num_rows) {
            return NULL;
        }
        return $query->row["category_id"];
    }

	    /**
     * Отримання списку виробників
     *
     * @param int|null $categoryID
     * @return array
     * @throws Exception
     */
    public function getVendors(?int $categoryID = null): array {

        if (empty($this->sid)) {
            throw new Exception('SID is empty. Authorization required.');
        }

        if ($categoryID !== null && $categoryID <= 0) {
            throw new Exception('Invalid categoryID.');
        }

        if ($categoryID !== null) {
            $url = $this->apiUrl . 'vendors/' . $categoryID . '/' . $this->sid;
        } else {
            $url = $this->apiUrl . 'vendors/' . $this->sid;
        }

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            throw new Exception('CURL error: ' . curl_error($ch));
        }

        curl_close($ch);

        $data = json_decode($response, true);

        if (!isset($data['status']) || $data['status'] != 1 || !isset($data['result'])) {
            throw new Exception('Brain API vendors error: ' . $response);
        }

        return $data['result'];
    }
	


    private function updateProductWeight($product_id, $value)
    {

        $value = floatval(str_replace(",", ".", $value));
        $this->debugLog("Вес товара: " . $value);
        $this->query("UPDATE `" . DB_PREFIX . "product` set weight = '" . $this->db->escape($value) . "' WHERE product_id = '" . (int) $product_id . "'");
    }
    private function updateProductLength($product_id, $value)
    {

        $value = floatval(str_replace(",", ".", $value));
        $this->debugLog("Длина товара: " . $value);
        $this->query("UPDATE `" . DB_PREFIX . "product` set length = '" . $this->db->escape($value) . "' WHERE product_id = '" . (int) $product_id . "'");
    }
    private function updateProductWidth($product_id, $value)
    {

        $value = floatval(str_replace(",", ".", $value));
        $this->debugLog("Ширина товара: " . $value);
        $this->query("UPDATE `" . DB_PREFIX . "product` set width = '" . $this->db->escape($value) . "' WHERE product_id = '" . (int) $product_id . "'");
    }
    private function updateProductHeight($product_id, $value)
    {

        $value = floatval(str_replace(",", ".", $value));
        $this->debugLog("Высота товара: " . $value);
        $this->query("UPDATE `" . DB_PREFIX . "product` set height = '" . $this->db->escape($value) . "' WHERE product_id = '" . (int) $product_id . "'");
    }
    private function setProductAttribute($product_id, $names, $values)
    {

        $name = $this->quote($names[$this->default_language_id]);
        $_name = utf8_strtolower($name);
        $value = trim($values[$this->default_language_id]);
        if (!$value) {
            return NULL;
        }
        if ($_name == "вес") {
            if (trim($value) != "") {
                $this->updateProductWeight($product_id, $value);
            }
        } else if ($_name == "минимум") {
            if (trim($value) != "") {
                $this->_obfuscated_FF9EA7AF8FA18D9E8EB398BF828CAD9BB8A3A9AE82BA81_($product_id, $value);
            }
        } else if ($_name == "длина") {
            $this->updateProductLength($product_id, $value);
        } else if ($_name == "ширина") {
            $this->updateProductWidth($product_id, $value);
        } else if ($_name == "высота") {
            $this->updateProductHeight($product_id, $value);
        } else {
            $update_attribute_group = $this->config->get("neoseo_brainapi_update_attribute_group");
            $attribute_group_prefix = $this->config->get("neoseo_brainapi_attribute_group_prefix");
            if ($update_attribute_group) {
                $exploded_name = explode($attribute_group_prefix, $name);
                $attributeGroupName = $exploded_name[0];
                if (isset($exploded_name[1])) {
                    $name = $exploded_name[1];
                }
            } else {
                $attributeGroupName = "Общие";
            }
            $sql = "SELECT a.attribute_id \n\t\t          FROM `" . DB_PREFIX . "attribute` a \n\t\t               LEFT JOIN `" . DB_PREFIX . "attribute_description`ad ON (a.attribute_id = ad.attribute_id AND ad.language_id = '" . (int) $this->default_language_id . "') \n\t\t         WHERE ad.name = '" . $this->db->escape($name) . "'";
            $query = $this->query($sql);
            if ($query->num_rows) {
                $attribute_id = (int) $query->row["attribute_id"];
            } else {
                $sql = "SELECT a.attribute_group_id \n\t\t\t          FROM `" . DB_PREFIX . "attribute_group` a \n\t\t\t               LEFT JOIN `" . DB_PREFIX . "attribute_group_description` ad ON (a.attribute_group_id = ad.attribute_group_id AND ad.language_id = '" . (int) $this->default_language_id . "') \n\t\t\t         WHERE ad.name='" . $this->db->escape($attributeGroupName) . "'";
                $query2 = $this->query($sql);
                if ($query2->num_rows) {
                    $attribute_group_id = (int) $query2->row["attribute_group_id"];
                } else {
                    $this->debugLog("Добавляем в базу новую группу атрибутов: " . $attributeGroupName);
                    $this->query("INSERT INTO " . DB_PREFIX . "attribute_group SET sort_order = '0'");
                    $attribute_group_id = $this->db->getLastId();
                    $this->query("DELETE FROM " . DB_PREFIX . "attribute_group_description WHERE attribute_group_id = '" . (int) $attribute_group_id . "'");
                    foreach ($this->languages as $language_code => $language_id) {
                        $sql = "INSERT INTO " . DB_PREFIX . "attribute_group_description SET \n\t\t\t\t\t               `attribute_group_id` = '" . (int) $attribute_group_id . "', \n\t\t\t\t\t               `language_id` = '" . (int) $language_id . "', \n\t\t\t\t\t               `name` = '" . $this->db->escape($attributeGroupName) . "'\n\t\t\t\t\t               ";
                        $this->query($sql);
                    }
                }
                $this->debugLog("Добавляем в базу новый атрибут: " . $name);
                $this->query("INSERT INTO " . DB_PREFIX . "attribute SET attribute_group_id = '" . (int) $attribute_group_id . "', sort_order = '0'");
                $attribute_id = $this->db->getLastId();
                $this->query("DELETE FROM " . DB_PREFIX . "attribute_description WHERE attribute_id = '" . (int) $attribute_id . "'");
                foreach ($this->languages as $language_code => $language_id) {
                    $this->query("INSERT INTO " . DB_PREFIX . "attribute_description SET attribute_id = '" . (int) $attribute_id . "', language_id = '" . (int) $language_id . "', name = '" . $this->quote($this->db->escape($names[$language_id])) . "'");
                }
            }
            $this->debugLog("Атрибут " . $name . ": " . $value);
            $this->query("DELETE FROM " . DB_PREFIX . "product_attribute WHERE product_id = '" . (int) $product_id . "' AND attribute_id = '" . (int) $attribute_id . "'");
            foreach ($this->languages as $language_code => $language_id) {
                $sql = "INSERT INTO " . DB_PREFIX . "product_attribute SET \n\t\t\t               `product_id` = '" . (int) $product_id . "', \n\t\t\t               `attribute_id` = '" . (int) $attribute_id . "', \n\t\t\t               `language_id` = '" . (int) $language_id . "', \n\t\t\t               `text` = '" . $this->quote($this->db->escape($values[$language_id])) . "'\n\t\t\t               ";
                $this->query($sql);
            }
        }
    }
    private function updateProductCategories($product_id, $categories)
    {

        $unique_categories = array_unique($categories);
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int) $product_id . "'");
        $category_id = array_shift($unique_categories);
        $this->debugLog("Основная категория: " . $category_id);
        if ($this->main_category) {
            $this->query("INSERT INTO " . DB_PREFIX . "product_to_category SET product_id = '" . (int) $product_id . "', category_id = '" . (int) $category_id . "', main_category=1");
        } else {
            $this->query("INSERT INTO " . DB_PREFIX . "product_to_category SET product_id = '" . (int) $product_id . "', category_id = '" . (int) $category_id . "'");
        }
        foreach ($unique_categories as $category_id) {
            $this->debugLog("Дополнительная категория: " . $category_id);
            $this->query("INSERT INTO " . DB_PREFIX . "product_to_category SET product_id = '" . (int) $product_id . "', category_id = '" . (int) $category_id . "'");
        }
    }
    private function updateProductImages($product_id, $images)
    {

        $sql = "DELETE FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int) $product_id . "'";
        $this->query($sql);
        if (!$images) {
            $sql = "UPDATE " . DB_PREFIX . "product SET image = '' WHERE product_id = '" . (int) $product_id . "'";
            $this->query($sql);
        } else {
            $main_image = array_shift($images);
            if (substr(VERSION, 0, 1) == "2" || substr(VERSION, 0, 1) == "3") {
                $image = "catalog/" . $main_image["path"];
            } else {
                $image = "data/" . $main_image["path"];
            }
            $this->debugLog("Основное изображение " . $image);
            $sql = "UPDATE " . DB_PREFIX . "product SET image = '" . $this->db->escape($image) . "' WHERE product_id = '" . (int) $product_id . "'";
            $this->query($sql);
            $sortOrder = 0;
            foreach ($images as $image) {
                if (substr(VERSION, 0, 1) == "2" || substr(VERSION, 0, 1) == "3") {
                    $image = "catalog/" . $image["path"];
                } else {
                    $image = "data/" . $image["path"];
                }
                $sortOrder++;
                $this->debugLog("Дополнительное изображение " . $image);
                $this->query("INSERT INTO " . DB_PREFIX . "product_image SET product_id = '" . (int) $product_id . "', image = '" . $this->db->escape(html_entity_decode($image, ENT_QUOTES, "UTF-8")) . "', sort_order = '" . (int) $sortOrder . "'");
            }
        }
    }
    public function compareImage($a, $b)
    {

        if ($a["sort_order"] == $b["sort_order"]) {
            return 0;
        }
        return $a["sort_order"] < $b["sort_order"] ? -1 : 1;
    }
    public function syncCategories(string $language_code = null): void
	{
	    $this->debugLog('Brain → OpenCart: sync categories');
	
	    // 1️⃣ отримуємо категорії з Brain
	    $categories = $this->getCategories($language_code);
	    if (!$categories) {
	        $this->debugLog('Отримано порожній список категорій від Brain');
	        return;
	    }

	    // 2️⃣ отримуємо вже існуючі звʼязки Brain ↔ OpenCart
	    $links = $this->getCategoryLinks();

	    foreach ($categories as $category_id => $cat) {

	        // визначаємо parent в OpenCart
	        $parent_oc_id = 0;
	        if ($cat['parent'] && isset($links[$cat['parent']])) {
	            $parent_oc_id = $links[$cat['parent']];
	        }

	        // службові поля
	        $level = $parent_oc_id ? 1 : 0;
	        $path  = (string)$category_id;

	        // 3️⃣ гарантуємо запис у brain_category
	        $this->ensureBrainCategory([
	            'brain_id'   => $category_id,
	            'parent_id'  => $cat['parent'],
	            'real'       => $cat['real'],
	            'name'       => $cat['name'],
	            'level'      => $level,
	            'path'       => $path,
	            'is_virtual' => $cat['real'] ? 0 : 1,
	        ]);

	        // 4️⃣ якщо ще немає в OpenCart — додаємо
	        if (!isset($links[$category_id])) {
	            $this->debugLog("Додаємо OpenCart категорію: " . $cat['name']);

	            $oc_id = $this->addOpencartCategory(
	                $cat['name'],
	                $parent_oc_id
	            );

	            // 5️⃣ зберігаємо звʼязок Brain ↔ OpenCart
	            $this->bindCategory($category_id, $oc_id);
	            $links[$category_id] = $oc_id;
	        }
	    }

	    $this->debugLog('Синхронізація категорій завершена');
	}

    public function syncProductsOLD()    {

        $this->debugLog("Старт синхронизации товаров");
        $this->load->model("catalog/product");
        $updateFilters = $this->config->get("neoseo_brainapi_product_update_filter") && !$this->price_only;
        $updateManufacturer = $this->config->get("neoseo_brainapi_product_update_filter") && !$this->price_only;
        $updateCategories = !$this->price_only;
        $updateAttributes = $this->config->get("neoseo_brainapi_product_update_attribute") && !$this->price_only;
        $updateDescription = $this->config->get("neoseo_brainapi_product_update_description") && !$this->price_only;
        $updateProductImages = $this->config->get("neoseo_brainapi_product_update_image") && !$this->price_only;
        $brainapi_stocks = $this->config->get("neoseo_brainapi_brainapi_stocks");
        $product_code = $this->config->get("neoseo_brainapi_product_code");
        $stocks_expected = $this->config->get("neoseo_brainapi_stocks_expected");
        $brain_categories_to_load = $this->config->get("neoseo_brainapi_categories_load");
        $this->debugLog("Используются склады " . print_r($brainapi_stocks, true));
        if ($updateCategories) {
            $this->syncCategories();
            $categories_data = $this->getCategories();
        }
        $categories = $this->getCategoryLinks();
        $currentCategory = 0;
        $totalCategories = count($categories);
        $this->debugLog("Количество категорий для обработки: " . $totalCategories);
        $productIndex = 0;
        foreach ($categories as $brain_category_id => $category_id) {
            if ($updateCategories) {
                if (!in_array($categories_data[$brain_category_id]["root"], $brain_categories_to_load)) {
                    $this->debugLog("Пропускаем категорию, так как она не выбрана '" . $categories_data[$brain_category_id]["name"] . "'");
                } else {
                    $this->debugLog("Обрабатываем категорию '" . $categories_data[$brain_category_id]["name"] . "'");
                }
            }
            $sql = "SELECT count(category_id) as cnt \n\t\t\t          FROM `" . DB_PREFIX . "category` \n\t\t\t         WHERE parent_id = " . (int) $category_id;
            $query = $this->query($sql);
            if (0 < $query->row["cnt"]) {
                $this->debugLog("Категория содержит дочерние, пропускаем ее");
            } else {
                if ($updateFilters) {
                    $brain_filter_to_filter = $this->_obfuscated_FF8FAE97B19C99AAB6A18D87A0A0938AB290A4B6A48C81_($brain_category_id, $category_id);
                }
                //if ($updateManufacturer) {
                //    $brain_vendors_to_manufacturers = $this->syncCategoryManufacturers($brain_category_id);
                //}
                $brain_products = $this->getProducts($brain_category_id);
                $this->debugLog("Количество товаров полученных из брейн в данной категории " . count($brain_products));
                foreach ($brain_products as $brain_product) {
                    if (!$brain_product) {
                    } else {
                        $productIndex++;
                        $brain_product_id = $brain_product["productID"];
                        $price = min($brain_product["retail_price_uah"], $brain_product["recommendable_price"]);
                        if (!(double) $price) {
                            $price = max($brain_product["retail_price_uah"], $brain_product["recommendable_price"]);
                        }
                        $quantity = 0;
                        if ($brainapi_stocks) {
                            foreach ($brainapi_stocks as $stock) {
                                if (isset($brain_product["stocks"][$stock])) {
                                    $quantity = $quantity + (int) $brain_product["available"][$stock];
                                }
                            }
                        } else {
                            $quantity = array_sum($brain_product["available"]);
                        }
                        if ($stocks_expected) {
                            foreach ($brainapi_stocks as $stock) {
                                if (isset($brain_product["stocks_expected"][$stock])) {
                                    $quantity++;
                                }
                            }
                        }
                        $sku = $brain_product["articul"];
                        $warranty = $brain_product["warranty"];
                        $product_id = $this->getProductIdByBrainProductId($brain_product["productID"]);
                        if ($this->price_only) {
                            if ($product_id) {
                                $sql = "UPDATE `" . DB_PREFIX . "product` set price = '" . $this->quote($price) . "', quantity = '" . (int) $quantity . "' WHERE product_id = " . (int) $product_id;
                                $this->query($sql);
                                $this->debugLog("Остаток по товару " . $product_id . "  " . $quantity);
                            }
                        } else {
                            if (!$product_id) {
                                $product_id = $this->getProductIdbySKUoModel($sku);
                                if ($product_id) {
                                    $this->bindProduct($product_id, $brain_product_id, $warranty);
                                }
                            }
                            if (!$product_id) {
                                $product_id = $this->getProductIdByName($brain_product["name"]);
                                if ($product_id) {
                                    $this->bindProduct($product_id, $brain_product_id, $warranty);
                                }
                            }
                            $descriptions = [];
                            foreach ($this->languages as $language_code => $language_id) {
                                $product_by_language = $this->get("product/" . $brain_product_id, ["lang" => $this->safeLanguageCode($language_code)]);
                                $descriptions[$language_id] = ["name" => $product_by_language["name"], "description" => $product_by_language["description"]];
                            }
                            $this->debugLog("Товар #" . $productIndex . ": " . $descriptions[$this->default_language_id]["name"]);
                            if (!$product_id) {
                                $this->debugLog("Создаем новый товар");
                                $sql = "INSERT INTO " . DB_PREFIX . "product SET \n\t\t\t\t\t\t\t\t  model = '" . $this->db->escape($sku) . "', \n\t\t\t\t\t\t\t\t  sku = '" . $this->db->escape($sku) . "', \n\t\t\t\t\t\t\t\t  upc = '', \n\t\t\t\t\t\t\t\t  ean = '', \n\t\t\t\t\t\t\t\t  jan = '', \n\t\t\t\t\t\t\t\t  isbn = '', \n\t\t\t\t\t\t\t\t  mpn = '', \n\t\t\t\t\t\t\t\t  location = '', \n\t\t\t\t\t\t\t\t  quantity = '" . (int) $quantity . "', \n\t\t\t\t\t\t\t\t  minimum = '1', \n\t\t\t\t\t\t\t\t  subtract = '" . (int) $this->config->get("neoseo_brainapi_product_initial_subtract") . "', \n\t\t\t\t\t\t\t\t  stock_status_id = '" . (int) $this->config->get("neoseo_brainapi_product_initial_stock_status") . "', \n\t\t\t\t\t\t\t\t  manufacturer_id = '0', \n\t\t\t\t\t\t\t\t  price = '" . (double) $price . "', \n\t\t\t\t\t\t\t\t  status = '" . (int) $this->config->get("neoseo_brainapi_product_initial_status") . "', \n\t\t\t\t\t\t\t\t  tax_class_id = '0', \n\t\t\t\t\t\t\t\t  date_added = NOW()";
                                $this->query($sql);
                                $product_id = $this->db->getLastId();
                                $this->debugLog("Остаток по товару " . $product_id . "  product_code" . $brain_product["product_code"] . "  " . $quantity);
                                $this->bindProduct($product_id, $brain_product_id, $warranty);
                                $this->query("DELETE FROM " . DB_PREFIX . "product_to_store WHERE product_id = '" . $product_id . "'");
                                $this->query("INSERT INTO " . DB_PREFIX . "product_to_store SET \n\t\t\t\t\t\t\t\t\tproduct_id = '" . $product_id . "', \n\t\t\t\t\t\t\t\t\tstore_id = '" . (int) $this->config->get("config_store_id") . "'");
                                $this->query("DELETE FROM " . DB_PREFIX . "product_description WHERE product_id = '" . $product_id . "'");
                                foreach ($descriptions as $language_id => $description) {
                                    $sql = "INSERT INTO " . DB_PREFIX . "product_description SET \n\t\t\t\t\t\t\t\t\t\tproduct_id = '" . (int) $product_id . "', \n\t\t\t\t\t\t                language_id = '" . (int) $language_id . "', \n\t\t\t\t\t\t                name = '" . $this->quote($this->db->escape($description["name"])) . "', \n\t\t\t\t\t\t                meta_keyword = '', \n\t\t\t\t\t\t                meta_description = '', \n\t\t\t\t\t\t                description = '" . $this->quote($this->db->escape($description["description"])) . "', \n\t\t\t\t\t\t                tag = ''\n\t\t\t\t\t\t                ";
                                    $this->query($sql);
                                }
                                if ($product_code && isset($brain_product["product_code"])) {
                                    $fieldValue = $brain_product["product_code"] ? (string) $brain_product["product_code"] : "";
                                    $this->query("UPDATE " . DB_PREFIX . "product SET `" . $this->db->escape($product_code) . "` = '" . $this->db->escape($fieldValue) . "' WHERE product_id = " . (int) $product_id);
                                }
                                $newProduct = true;
                            } else {
                                $this->debugLog("Обновляем описание товара");
                                if ($updateDescription) {
                                    foreach ($descriptions as $language_id => $description) {
                                        $sql = "UPDATE `" . DB_PREFIX . "product_description` SET \n\t\t\t\t\t\t                name = '" . $this->quote($this->db->escape($description["name"])) . "', \n\t\t\t\t\t\t                description = '" . $this->quote($this->db->escape($description["description"])) . "' \n\t\t\t\t\t\t             WHERE product_id = '" . (int) $product_id . "' \n\t\t\t\t\t\t               AND language_id = '" . (int) $language_id . "' \n\t\t\t\t\t\t                ";
                                        $this->query($sql);
                                    }
                                }
                                $sql = "SELECT * FROM `" . DB_PREFIX . "product_to_brain_product` WHERE product_id = " . (int) $product_id;
                                $query = $this->query($sql);
                                $product_data = $query->row;
                                if (!$brain_product["available"] && $quantity == 0) {
                                    if ($product_data) {
                                        if ($this->removableProduct($product_data["last_available"])) {
                                            $this->debugLog("Товар отсутствует в базе больше месяца и будет удален");
                                            $this->model_catalog_product->deleteProduct($product_id);
                                        } else {
                                            $this->debugLog("Товар отсутствует и будет отключен");
                                            $this->makeProductUnavailable($product_id);
                                        }
                                    }
                                } else {
                                    $sql = "UPDATE `" . DB_PREFIX . "product` set price = '" . $this->quote($price) . "', quantity = '" . (int) $quantity . "' WHERE product_id = " . (int) $product_id;
                                    $this->query($sql);
                                    $this->debugLog("Остаток по товару " . $product_id . "  " . $quantity);
                                }
                                $newProduct = false;
                            }
                            if ($newProduct || $updateCategories) {
                                $categories = [$category_id];
                                if ($this->config->get("neoseo_brainapi_product_add_parent_categories")) {
                                    $categories = array_merge($categories, $this->getParentCategoryIds($category_id));
                                }
                                $this->updateProductCategories($product_id, $categories);
                            }
                            if ($updateProductImages) {
                                $images = $this->getBrainProductImages($brain_product_id);
                                $product_images = [];
                                if ($images) {
                                    foreach ($images as $image) {
                                        $basename = basename($image["large_image"]);
                                        if (substr(VERSION, 0, 1) == "2" || substr(VERSION, 0, 1) == "3") {
                                            $subfolder = "catalog";
                                        } else {
                                            $subfolder = "data";
                                        }
                                        $subfolder2 = substr($brain_product_id, 0, 2);
                                        if (!file_exists(DIR_IMAGE . $subfolder . "/" . $subfolder2)) {
                                            mkdir(DIR_IMAGE . $subfolder . "/" . $subfolder2);
                                        }
                                        $subfolder3 = substr($brain_product_id, 2, 2);
                                        if (!file_exists(DIR_IMAGE . $subfolder . "/" . $subfolder2 . "/" . $subfolder3)) {
                                            mkdir(DIR_IMAGE . $subfolder . "/" . $subfolder2 . "/" . $subfolder3);
                                        }
                                        if (!file_exists(DIR_IMAGE . $subfolder . "/" . $subfolder2 . "/" . $subfolder3 . "/" . $brain_product_id)) {
                                            mkdir(DIR_IMAGE . $subfolder . "/" . $subfolder2 . "/" . $subfolder3 . "/" . $brain_product_id);
                                        }
                                        $local_path = $subfolder . "/" . $subfolder2 . "/" . $subfolder3 . "/" . $brain_product_id . "/" . $basename;
                                        if (!file_exists(DIR_IMAGE . $local_path)) {
                                            $image_content = file_get_contents($image["large_image"]);
                                            file_put_contents(DIR_IMAGE . $local_path, $image_content);
                                        }
                                        $product_images[] = ["path" => $subfolder2 . "/" . $subfolder3 . "/" . $brain_product_id . "/" . $basename, "sort_order" => $image["priority"]];
                                    }
                                    uasort($product_images, [$this, "compareImage"]);
                                }
                                $this->updateProductImages($product_id, $product_images);
                            }
                            if ($updateAttributes) {
                                $attributes = $this->getBrainProductAttributes($brain_product_id);
                                $this->debugLog("Убираем старые атрибуты товара: " . $product_id);
                                $sql = "DELETE FROM " . DB_PREFIX . "product_attribute WHERE product_id = '" . (int) $product_id . "'";
                                $this->query($sql);
                                foreach ($attributes as $language_id => $attribute) {
                                    $this->setProductAttribute($product_id, $attribute["names"], $attribute["values"]);
                                }
                                if ($this->hasNeoSeoFilter || $this->hasOcFilter) {
                                    $this->debugLog("Убираем старые фильтры товара: " . $product_id);
                                    if ($this->hasNeoSeoFilter) {
                                        $sql = "DELETE FROM `" . DB_PREFIX . "filter_option_value_to_product` WHERE product_id = '" . (int) $product_id . "'";
                                    } else if ($this->hasOcFilter) {
                                        $sql = "DELETE FROM `" . DB_PREFIX . "ocfilter_option_value_to_product` WHERE product_id = '" . (int) $product_id . "'";
                                    }
                                    $this->query($sql);
                                    foreach ($attributes as $language_id => $attribute) {
                                        if (!$attribute["filter_id"] || !isset($brain_filter_to_filter[$attribute["filter_id"]])) {
                                        } else {
                                            $option_data = $brain_filter_to_filter[$attribute["filter_id"]];
                                            if ($this->hasNeoSeoFilter) {
                                                $sql = "INSERT INTO `" . DB_PREFIX . "filter_option_value_to_product` SET\n\t\t\t\t\t\t\t\t               `product_id` = '" . (int) $product_id . "',\n\t\t\t\t\t\t\t\t               `option_id` =  '" . (int) $option_data["option_id"] . "',\n\t\t\t\t\t\t\t\t               `option_value_id` =  '" . (int) $option_data["option_value_id"] . "'\n\t\t\t\t\t\t\t\t               ";
                                            } else if ($this->hasOcFilter) {
                                                $sql = "INSERT INTO `" . DB_PREFIX . "ocfilter_option_value_to_product` SET\n\t\t\t\t\t\t\t\t               `product_id` = '" . (int) $product_id . "',\n\t\t\t\t\t\t\t\t               `option_id` =  '" . (int) $option_data["option_id"] . "',\n\t\t\t\t\t\t\t\t               `value_id` =  '" . (int) $option_data["option_value_id"] . "'\n\t\t\t\t\t\t\t\t               ";
                                            }
                                            $this->query($sql);
                                        }
                                    }
                                }
                            }
                            if ($updateManufacturer) {
                                if (isset($brain_vendors_to_manufacturers[$brain_product["vendorID"]])) {
                                    $manufacturer_id = $brain_vendors_to_manufacturers[$brain_product["vendorID"]];
                                } else {
                                    $manufacturer_id = 0;
                                }
                                $sql = "UPDATE `" . DB_PREFIX . "product` SET\n\t\t\t\t\t\t\t\t\t`manufacturer_id` = '" . (int) $manufacturer_id . "'\n\t\t\t\t\t\t\t\t\t WHERE product_id = '" . (int) $product_id . "'";
                                $this->query($sql);
                            }
                            if (1 == $this->config->get("neoseo_seogen_status")) {
                                $this->load->model("tool/neoseo_seogen");
                                $this->model_tool_neoseo_seogen->urlifyProduct($product_id);
                            } else if ($this->config->get("seogen_status")) {
                                $this->debugLog("Формируем ЧПУ для товара " . $product_id);
                                $this->load->model("module/seogen");
                                $this->model_module_seogen->urlifyProduct($product_id);
                            }
                        }
                    }
                }
                $currentCategory++;
                $this->debugLog("Обработано категорий " . (int) $currentCategory . " из " . (int) $totalCategories);
            }
        }
        $this->debugLog("Синхронизация закончена");
    }

	private function prepareProductImage(array $product, int $product_id = -1): string
	{
	    $image_url = '';

	    if (!empty($product['full_image']) && strpos($product['full_image'], 'no-photo-api') === false) {
	        $image_url = $product['full_image'];
	    } elseif (!empty($product['medium_image']) && strpos($product['medium_image'], 'no-photo-api') === false) {
	        $image_url = $product['medium_image'];
	    }

	    if (!$image_url) {
	        return '';
	    }

	    return $this->saveImage(
	        DIR_IMAGE . 'catalog/',
	        'products',
	        $image_url,
	        1,
	        $product_id
	    );
	}

	private function getManufacturerIdByBrainVendor(int $brain_vendor_id): int
	{
	    // 1. пробуємо знайти звʼязок
	    $query = $this->query("
	        SELECT manufacturer_id
	        FROM pdp_manufacturer_to_brain_vendor
	        WHERE brain_vendor_id = " . (int)$brain_vendor_id . "
	        LIMIT 1
	    ");

	    if (!empty($query->row['manufacturer_id'])) {
	        return (int)$query->row['manufacturer_id'];
	    }

	    // 2. якщо нема — створюємо порожнього виробника
	    $this->debugLog("Создаем нового производителя для brain_vendor_id=" . $brain_vendor_id);

	    $this->query("
	        INSERT INTO " . DB_PREFIX . "manufacturer
	        SET sort_order = 0
	    ");

	    $manufacturer_id = (int)$this->db->getLastId();

	    // 3. привʼязка до магазину
	    $this->query("
	        INSERT INTO " . DB_PREFIX . "manufacturer_to_store
	        SET manufacturer_id = " . (int)$manufacturer_id . ",
	            store_id = " . (int)$this->config->get('config_store_id')
	    );

	    // 4. звʼязок з Brain
	    $this->query("
	        INSERT INTO pdp_manufacturer_to_brain_vendor
	        SET manufacturer_id = " . (int)$manufacturer_id . ",
	            brain_vendor_id = " . (int)$brain_vendor_id
	    );

	    return $manufacturer_id;
	}

	public function syncManufacturer()
	{
	    $this->debugLog("Старт синхронізації виробників (Brain → OpenCart)");

	    // 1. Отримуємо виробників Brain
	    try {
	        $this->debugLog("Отримуємо список виробників Brain");
	        $vendors = $this->get('vendors'); // $vendors вже масив
	    } catch (\Throwable $e) {
	        $this->debugLog("Помилка запиту Brain vendors: " . $e->getMessage());
	        return;
	    }

	    if (empty($vendors) || !is_array($vendors)) {
	        $this->debugLog("Brain повернув некоректну відповідь vendors");
	        return;
	    }

	    // 2. Щоб не обробляти один vendorID кілька разів
	    $processed_vendors = [];

	    foreach ($vendors as $vendor) {

	        if (empty($vendor['vendorID']) || empty($vendor['name'])) {
	            continue;
	        }

	        $brain_vendor_id = (int)$vendor['vendorID'];

	        // пропускаємо повтори vendorID (через categoryID)
	        if (isset($processed_vendors[$brain_vendor_id])) {
	            continue;
	        }
	        $processed_vendors[$brain_vendor_id] = true;

	        $name = trim($vendor['name']);

	        // 3. Перевіряємо, чи вже є звʼязок Brain ↔ OpenCart
	        $query = $this->query("
	            SELECT manufacturer_id
	            FROM pdp_manufacturer_to_brain_vendor
	            WHERE brain_vendor_id = " . (int)$brain_vendor_id . "
	            LIMIT 1
	        ");

	        if (!empty($query->row['manufacturer_id'])) {
	            continue; // вже синхронізовано
	        }

	        // 4. Шукаємо виробника в OpenCart по імені
	        $manufacturer_id = $this->findManufacturerByName($name);

	        // 5. Якщо не знайдено — створюємо
	        if (!$manufacturer_id) {
	            $this->debugLog("Створюємо виробника: " . $name);

	            $this->query("
	                INSERT INTO " . DB_PREFIX . "manufacturer
	                SET name = '" . $this->db->escape($name) . "',
	                    sort_order = 0
	            ");

	            $manufacturer_id = (int)$this->db->getLastId();

	            // Привʼязка до магазину
	            $this->query("
	                INSERT INTO " . DB_PREFIX . "manufacturer_to_store
	                SET manufacturer_id = " . (int)$manufacturer_id . ",
	                    store_id = " . (int)$this->config->get('config_store_id')
	            );
	        }

	        // 6. Зберігаємо звʼязок Brain ↔ OpenCart
	        $this->query("
	            INSERT INTO pdp_manufacturer_to_brain_vendor
	            SET manufacturer_id = " . (int)$manufacturer_id . ",
	                brain_vendor_id = " . (int)$brain_vendor_id
	        );
	    }

	    $this->debugLog("Синхронізація виробників завершена");
	}

	public function syncProducts()
	{
	    $this->debugLog("Старт синхронизации товаров (только sync=1)");

	    // 1. беремо тільки категорії для синку товарів
	    $query = $this->query("
	        SELECT brain_category_id, category_id
	        FROM pdp_brain_category
	        WHERE sync = 1
	          AND category_id IS NOT NULL
	    ");

	    if (!$query->rows) {
	        $this->debugLog("Нет категорий для синхронизации товаров");
	        return;
	    }

	    foreach ($query->rows as $row) {

	        $brain_category_id = (int)$row['brain_category_id'];
	        $category_id       = (int)$row['category_id'];

	        $products = $this->getProducts($brain_category_id);

	        foreach ($products as $product) {

	            // ❌ архівні не чіпаємо взагалі
	            if ((int)$product['is_archive'] === 1) {
	                continue;
	            }

	            $brain_product_id = (int)$product['productID'];

	            // виробник
	            $manufacturer_id = $this->getManufacturerIdByBrainVendor((int)$product['vendorID']);

	            // перевірка існування товару
	            $link = $this->query("
	                SELECT product_id
	                FROM pdp_product_to_brain_product
	                WHERE brain_product_id = " . $brain_product_id
	            );

	            /* ================= UPDATE ================= */
	            if (!empty($link->row['product_id'])) {

	                $product_id = (int)$link->row['product_id'];
	                

	                $this->query("
	                    UPDATE " . DB_PREFIX . "product SET
	                        model = '" . $this->db->escape($product['articul']) . "',
	                        mpn = '" . $this->db->escape($product['product_code']) . "',
	                        ean = '" . $this->db->escape($product['EAN']) . "',
	                        weight = '" . (float)$product['weight'] . "',
	                        price = '" . (float)$product['price_uah'] . "',
	                        quantity = '" . (int)$product['quantity_package_sale'] . "',
	                        manufacturer_id = '" . (int)$manufacturer_id . "',
	                        
	                        status = 1,
	                        date_modified = NOW()
	                    WHERE product_id = " . $product_id
	                );

	                foreach ($this->languages as $language_id) {
	                    $this->query("
	                        UPDATE " . DB_PREFIX . "product_description SET
	                            name = '" . $this->db->escape($product['name']) . "',
	                            meta_title = '" . $this->db->escape($product['name']) . "',
	                            meta_description = '" . $this->db->escape($product['brief_description']) . "',
	                            meta_keyword = '" . $this->db->escape($product['name']) . "'
	                        WHERE product_id = " . $product_id . "
	                          AND language_id = " . (int)$language_id
	                    );
	                }

	                $this->query("
	                    UPDATE pdp_product_to_brain_product SET
	                        warranty = '" . $this->db->escape($product['warranty']) . "',
	                        last_available = NOW()
	                    WHERE brain_product_id = " . $brain_product_id
	                );

	            /* ================= INSERT ================= */
	            } else {

	                $image = $this->prepareProductImage($product);

	                $product_id = $this->addProduct([
	                    'model'           => $product['articul'],
	                    'mpn'             => $product['product_code'],
	                    'ean'             => $product['EAN'],
	                    'weight'          => (float)$product['weight'],
	                    'price'           => (float)$product['price_uah'],
	                    'quantity'        => (int)$product['quantity_package_sale'],
	                    'manufacturer_id' => $manufacturer_id,
	                    'status'          => 1,
	                    'image'           => $image,
	                    'name'            => $product['name'],
	                    'description'     => $product['brief_description'],
	                    'category_id'     => $category_id
	                ]);

	                if ($product_id) {
	                    $this->query("
	                        INSERT INTO pdp_product_to_brain_product SET
	                            product_id = " . (int)$product_id . ",
	                            brain_product_id = " . $brain_product_id . ",
	                            warranty = '" . $this->db->escape($product['warranty']) . "',
	                            last_available = NOW()
	                    ");
	                }
	            }
	        }
	    }

	    $this->debugLog("Синхронизация товаров завершена");
	}

	protected function findManufacturerByName(string $name): int
	{
	    $query = $this->db->query("
	        SELECT manufacturer_id
	        FROM " . DB_PREFIX . "manufacturer
	        WHERE LCASE(name) = '" . $this->db->escape(mb_strtolower($name)) . "'
	        LIMIT 1
	    ");

	    return $query->row['manufacturer_id'] ?? 0;
	}
    
    public function priceOnly()
    {

        $this->debugLog("Синхронизируем только цену");
        $this->price_only = true;
        $this->syncProducts();
    }

	private function getProducts($category_id, $offset = 0)
	{
	    $products = [];

	    $params = [
	        "lang"   => $this->safeLanguageCode(),
	        "limit"  => 100,
	        "offset" => $offset,
	        "sortby" => "productID",
	        "order"  => "asc"
	    ];

	    // Перший запит
	    $products_data = $this->get("products/" . (int)$category_id, $params);

	    if (
	        !isset($products_data['status']) ||
	        (int)$products_data['status'] !== 1 ||
	        empty($products_data['result']['list'])
	    ) {
	        $this->debugLog("Товары не получены для категории " . $category_id);
	        return [];
	    }

	    $products = $products_data['result']['list'];
	    $count    = (int)$products_data['result']['count'];
	    $offset  += count($products);

	    $this->debugLog("Получено {$offset} товаров из {$count} (начальный запрос)");

	    // Основний цикл пагінації
	    while ($offset < $count) {
	        sleep(1); // пауза 1 секунда між запитами

	        $params['offset'] = $offset;
	        $products_data = $this->get("products/" . (int)$category_id, $params);

	        if (empty($products_data['result']['list'])) {
	            $this->debugLog("Больше товаров не найдено для категории " . $category_id);
	            break;
	        }

	        $products = array_merge($products, $products_data['result']['list']);
	        $offset += count($products_data['result']['list']);

	        $this->debugLog("Получено {$offset} товаров из {$count}");
	    }

	    $this->debugLog("Все товары получены для категории {$category_id} (всего: {$count})");

	    return $products;
	}

    private function getBrainProductImages($brain_product_id)
    {

        $path = "product_pictures/" . $brain_product_id;
        return $this->get($path);
    }
    private function getBrainProductAttributes($brain_product_id)
    {

        $raw_attributes = [];
        foreach ($this->languages as $language_code => $language_id) {
            $raw_attributes[$language_id] = $this->get("product_options/" . $brain_product_id, ["lang" => $this->safeLanguageCode($language_code)]);
        }
        $attributes = [];
        foreach ($raw_attributes as $language_id => $language_attributes) {
            foreach ($language_attributes as $attribute) {
                if (!isset($attributes[$attribute["OptionID"]])) {
                    $attributes[$attribute["OptionID"]] = ["names" => [], "values" => [], "filter_id" => isset($attribute["FilterID"]) ? $attribute["FilterID"] : 0];
                }
                $attributes[$attribute["OptionID"]]["names"][$language_id] = $attribute["OptionName"];
                $attributes[$attribute["OptionID"]]["values"][$language_id] = $attribute["ValueName"];
            }
        }
        return $attributes;
    }

    private function getManufacturerId($names)
    {

        $store_id = $this->config->get("config_store_id");
        $name = $names[$this->default_language_id];
        $sql = "SELECT manufacturer_id FROM " . DB_PREFIX . "manufacturer WHERE name='" . $this->quote($this->db->escape($name)) . "'";
        $query = $this->query($sql);
        if ($query->num_rows) {
            return (int) $query->row["manufacturer_id"];
        }
        $this->debugLog("Добавляем в базу нового производителя: " . $name);
        if ($this->hasManufacturerName) {
            $this->query("INSERT INTO " . DB_PREFIX . "manufacturer SET name = '" . $this->quote($this->db->escape($name)) . "', sort_order = '0'");
        } else {
            $this->query("INSERT INTO " . DB_PREFIX . "manufacturer SET sort_order = '0'");
        }
        $manufacturer_id = $this->db->getLastId();
        $this->query("DELETE FROM " . DB_PREFIX . "manufacturer_to_store WHERE manufacturer_id = '" . (int) $manufacturer_id . "'");
        $this->query("INSERT INTO " . DB_PREFIX . "manufacturer_to_store SET manufacturer_id = '" . (int) $manufacturer_id . "', store_id = '" . (int) $store_id . "'");
        if ($this->hasManufacturerDescription) {
            $this->query("DELETE FROM " . DB_PREFIX . "manufacturer_description WHERE manufacturer_id = '" . (int) $manufacturer_id . "'");
            foreach ($names as $language_id => $name) {
                if ($this->hasManufacturerDescriptionName) {
                    $this->query("INSERT INTO " . DB_PREFIX . "manufacturer_description SET manufacturer_id = '" . (int) $manufacturer_id . "', language_id = '" . (int) $language_id . "', meta_keyword = '', meta_description = '', description = '', `name`='" . $this->db->escape($name) . "'");
                } else {
                    $this->query("INSERT INTO " . DB_PREFIX . "manufacturer_description SET manufacturer_id = '" . (int) $manufacturer_id . "', language_id = '" . (int) $language_id . "', meta_keyword = '', meta_description = '', description = ''");
                }
            }
        }

    }
    private function syncCategoryManufacturers($category_id)
    {

        $raw_vendors = [];
        foreach ($this->languages as $language_code => $language_id) {
            $raw_vendors[$language_id] = $this->get("vendors/" . $category_id, ["lang" => $this->safeLanguageCode($language_code)]);
        }
        $vendors = [];
        foreach ($raw_vendors as $language_id => $language_vendors) {
            foreach ($language_vendors as $vendor) {
                $vendor_id = $vendor["vendorID"];
                if (!isset($vendors[$vendor_id])) {
                    $vendors[$vendor_id] = [];
                }
                $vendors[$vendor_id][$language_id] = $vendor["name"];
            }
        }
        $brain_vendor_to_manufacturers = [];
        foreach ($vendors as $vendor_id => $vendor_names) {
            $brain_vendor_to_manufacturers[$vendor_id] = $this->getManufacturerId($vendor_names);
        }
        return $brain_vendor_to_manufacturers;
    }
    private function getBrainCategoryFilters($category_id)
    {

        $raw_filters = [];
        foreach ($this->languages as $language_code => $language_id) {
            $raw_filters[$language_id] = $this->get("filters_all/" . $category_id, ["lang" => $this->safeLanguageCode($language_code)]);
        }
        $filters = [];
        foreach ($raw_filters as $language_id => $language_filters) {
            foreach ($language_filters as $filter) {
                $option_id = $filter["optionID"];
                if (!isset($filters[$option_id])) {
                    $filters[$option_id] = ["names" => [], "values" => []];
                }
                $filters[$option_id]["names"][$language_id] = $filter["name"];
                foreach ($filter["filters"] as $value) {
                    $option_value_id = $value["filterID"];
                    if (!isset($filters[$option_id]["values"][$option_value_id])) {
                        $filters[$option_id]["values"][$option_value_id] = [];
                    }
                    $filters[$option_id]["values"][$option_value_id][$language_id] = $value["name"];
                }
            }
        }
        return $filters;
    }
    private function _obfuscated_FF8FAE97B19C99AAB6A18D87A0A0938AB290A4B6A48C81_($brain_category_id, $category_id)
    {

        $brain_filter_to_filter = [];
        if (!$this->hasOcFilter && !$this->hasNeoSeoFilter) {
            return NULL;
        }
        $this->debugLog("Выполняем синхронизацию фильтров");
        $_obfuscated_0D0B080E235B2219162D351238040A181D3C222D135B11_ = $this->getBrainCategoryFilters($brain_category_id);
        $_obfuscated_0D2A082212273D233931033B22171D17053D3D38061422_ = [];
        foreach ($_obfuscated_0D0B080E235B2219162D351238040A181D3C222D135B11_ as $_obfuscated_0D0D1F1926030A253D221306033E0D3C11162B18350622_ => $_obfuscated_0D31291C0B130236323209242E3837341C3B2A16240401_) {
            $option_id = $this->_obfuscated_FFBA9991B78BA197878197BD83B29285859CB086B098A1_($_obfuscated_0D31291C0B130236323209242E3837341C3B2A16240401_["names"]);
            $_obfuscated_0D2A082212273D233931033B22171D17053D3D38061422_[$option_id] = 1;
            foreach ($_obfuscated_0D31291C0B130236323209242E3837341C3B2A16240401_["values"] as $_obfuscated_0D1634121B222B153C3C1D2F240C3F0703111411241722_ => $_obfuscated_0D091B1F5C330735161B3F0F11210635302D1F2C0B3C32_) {
                $option_value_id = $this->_obfuscated_FF97AA8AADA6B6B1B1A08495A0AAA8BDBA89A1BD93AE81_($option_id, $_obfuscated_0D091B1F5C330735161B3F0F11210635302D1F2C0B3C32_);
                $brain_filter_to_filter[$_obfuscated_0D1634121B222B153C3C1D2F240C3F0703111411241722_] = ["option_id" => $option_id, "option_value_id" => $option_value_id];
            }
        }
        if ($this->hasNeoSeoFilter) {
            $sql = "DELETE FROM " . DB_PREFIX . "filter_option_to_category WHERE category_id = '" . (int) $category_id . "'";
        } else {
            $sql = "DELETE FROM " . DB_PREFIX . "ocfilter_option_to_category WHERE category_id = '" . (int) $category_id . "'";
        }
        $this->query($sql);
        foreach (array_keys($_obfuscated_0D2A082212273D233931033B22171D17053D3D38061422_) as $option_id) {
            if ($this->hasNeoSeoFilter) {
                $sql = "INSERT  INTO " . DB_PREFIX . "filter_option_to_category SET \n\t\t\t\t\t\t\t\t\t`option_id` = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t\t\t`category_id` = '" . (int) $category_id . "'\n\t\t\t\t\t\t\t\t\t";
            } else {
                $sql = "INSERT  INTO " . DB_PREFIX . "ocfilter_option_to_category SET \n\t\t\t\t\t\t\t\t\t`option_id` = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t\t\t`category_id` = '" . (int) $category_id . "'\n\t\t\t\t\t\t\t\t\t";
            }
            $this->query($sql);
        }
        return $brain_filter_to_filter;
    }
    
    private function translit($string)
    {

        $_obfuscated_0D182F231A0A2A2A0B3E1E3C150C303015233F311D2E11_ = ["а" => "a", "б" => "b", "в" => "v", "г" => "g", "ґ" => "g", "д" => "d", "е" => "e", "є" => "je", "ё" => "e", "ж" => "zh", "з" => "z", "и" => "i", "і" => "i", "ї" => "ji", "й" => "j", "к" => "k", "л" => "l", "м" => "m", "н" => "n", "о" => "o", "п" => "p", "р" => "r", "с" => "s", "т" => "t", "у" => "u", "ф" => "f", "х" => "h", "ц" => "ts", "ч" => "ch", "ш" => "sh", "щ" => "sch", "ъ" => "", "ы" => "y", "ь" => "", "э" => "e", "ю" => "ju", "я" => "ja", " " => "-"];
        $string = mb_strtolower($string, "UTF-8");
        $string = preg_replace("![^a-zа-яёйъ0-9]+!isu", "-", $string);
        $string = $this->clear($string, "-");
        $string = strtr($string, $_obfuscated_0D182F231A0A2A2A0B3E1E3C150C303015233F311D2E11_);
        $string = preg_replace("!\\-{2,}!si", "-", $string);
        return $string;
    }
    
    private function _obfuscated_FFA9AB87B0A9B1BA989E8AB99392C0AD919AA4B7B4A281_($name)
    {

        $_obfuscated_0D163D06211B18082D1B1D30021D353F010630152D1932_ = 0;
        $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ = $this->translit($name);
        $result = $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_;
        while (true) {
            if ($this->hasNeoSeoFilter) {
                $sql = "SELECT * FROM " . DB_PREFIX . "filter_option WHERE keyword ='" . $this->db->escape($result) . "'";
            } else {
                $sql = "SELECT * FROM " . DB_PREFIX . "ocfilter_option WHERE keyword ='" . $this->db->escape($result) . "'";
            }
            $query = $this->query($sql);
            if (!$query->num_rows) {
                break;
            }
            $result = $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ . "-" . ++$_obfuscated_0D163D06211B18082D1B1D30021D353F010630152D1932_;
        }
        return $result;
    }
    protected function _obfuscated_FFBA9991B78BA197878197BD83B29285859CB086B098A1_($optionNames)
    {

        $_obfuscated_0D29030B2D0E5C0F23081D350B29121B063808392D2432_ = $optionNames[$this->default_language_id];
        if ($this->hasNeoSeoFilter) {
            $sql = "SELECT option_id \n                  FROM `" . DB_PREFIX . "filter_option_description` \n                 WHERE `language_id` = " . (int) $this->default_language_id . " \n                   AND name = '" . $this->db->escape($_obfuscated_0D29030B2D0E5C0F23081D350B29121B063808392D2432_) . "'";
        } else {
            $sql = "SELECT option_id \n                  FROM `" . DB_PREFIX . "ocfilter_option_description` \n                 WHERE `language_id` = " . (int) $this->default_language_id . " \n                   AND name = '" . $this->db->escape($_obfuscated_0D29030B2D0E5C0F23081D350B29121B063808392D2432_) . "'";
        }
        $query = $this->query($sql);
        if ($query->num_rows) {
            return (int) $query->row["option_id"];
        }
        $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ = $this->_obfuscated_FFA9AB87B0A9B1BA989E8AB99392C0AD919AA4B7B4A281_($_obfuscated_0D29030B2D0E5C0F23081D350B29121B063808392D2432_);
        if ($this->hasNeoSeoFilter) {
            $sql = "INSERT INTO " . DB_PREFIX . "filter_option SET \n\t\t\t\t\t\t   `type` = 'checkbox', \n\t\t\t\t\t\t   `status` = 1, \n\t\t\t\t\t\t   `keyword` = '" . $this->db->escape($_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_) . "'\n\t\t\t\t\t\t   ";
        } else {
            $sql = "INSERT INTO " . DB_PREFIX . "ocfilter_option SET \n\t\t\t\t\t\t   `type` = 'checkbox', \n\t\t\t\t\t\t   `status` = 1, \n\t\t\t\t\t\t   `keyword` = '" . $this->db->escape($_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_) . "'\n\t\t\t\t\t\t   ";
        }
        $this->query($sql);
        $option_id = $this->db->getLastId();
        if ($this->hasNeoSeoFilter) {
            $sql = "DELETE FROM `" . DB_PREFIX . "filter_option_description` WHERE option_id = '" . (int) $option_id . "'";
        } else {
            $sql = "DELETE FROM `" . DB_PREFIX . "ocfilter_option_description` WHERE option_id = '" . (int) $option_id . "'";
        }
        $this->query($sql);
        foreach ($this->languages as $language_code => $language_id) {
            if ($this->hasNeoSeoFilter) {
                $sql = "INSERT INTO " . DB_PREFIX . "filter_option_description SET \n\t\t\t\t\t\t\t   option_id = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t   language_id = '" . (int) $language_id . "', \n\t\t\t\t\t\t\t   name = '" . $this->quote($this->db->escape($optionNames[$language_id])) . "'\n\t\t\t\t\t\t\t   ";
            } else {
                $sql = "INSERT INTO " . DB_PREFIX . "ocfilter_option_description SET \n\t\t\t\t\t\t\t   option_id = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t   language_id = '" . (int) $language_id . "', \n\t\t\t\t\t\t\t   name = '" . $this->quote($this->db->escape($optionNames[$language_id])) . "'\n\t\t\t\t\t\t\t   ";
            }
            $this->query($sql);
        }
        return $option_id;
    }
    private function _obfuscated_FF858AB98AA2B5A09495B292948F9B85888F958B9CB481_($name)
    {

        $_obfuscated_0D163D06211B18082D1B1D30021D353F010630152D1932_ = 0;
        $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ = $this->translit($name);
        $result = $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_;
        while (true) {
            if ($this->hasNeoSeoFilter) {
                $sql = "SELECT * FROM " . DB_PREFIX . "filter_option_value WHERE keyword ='" . $this->db->escape($result) . "'";
            } else {
                $sql = "SELECT * FROM " . DB_PREFIX . "ocfilter_option_value WHERE keyword ='" . $this->db->escape($result) . "'";
            }
            $query = $this->query($sql);
            if (!$query->num_rows) {
                break;
            }
            $result = $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ . "-" . ++$_obfuscated_0D163D06211B18082D1B1D30021D353F010630152D1932_;
        }
        return $result;
    }
    protected function _obfuscated_FF97AA8AADA6B6B1B1A08495A0AAA8BDBA89A1BD93AE81_($option_id, $optionValueNames)
    {

        $_obfuscated_0D1910022A171F1C313C06113C123B2431123C07284022_ = $optionValueNames[$this->default_language_id];
        if ($this->hasNeoSeoFilter) {
            $sql = "SELECT option_value_id \n                      FROM `" . DB_PREFIX . "filter_option_value_description` \n                     WHERE `language_id` = '" . (int) $this->default_language_id . "' \n                       AND `option_id` = '" . (int) $option_id . "'\n                       AND `name` = '" . $this->db->escape($_obfuscated_0D1910022A171F1C313C06113C123B2431123C07284022_) . "'";
        } else {
            $sql = "SELECT value_id \n                      FROM `" . DB_PREFIX . "ocfilter_option_value_description` \n                     WHERE `language_id` = " . (int) $this->default_language_id . " \n                       AND `option_id` = '" . (int) $option_id . "'\n                       AND `name` = '" . $this->db->escape($_obfuscated_0D1910022A171F1C313C06113C123B2431123C07284022_) . "'";
        }
        $query = $this->query($sql);
        if ($query->num_rows) {
            return (int) $query->row["value_id"];
        }
        $_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_ = $this->_obfuscated_FF858AB98AA2B5A09495B292948F9B85888F958B9CB481_($_obfuscated_0D1910022A171F1C313C06113C123B2431123C07284022_);
        if ($this->hasNeoSeoFilter) {
            $sql = "INSERT INTO " . DB_PREFIX . "filter_option_value SET \n                           `option_id` = '" . (int) $option_id . "',\n\t\t\t\t\t\t   `keyword` = '" . $this->db->escape($_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_) . "'\n\t\t\t\t\t\t   ";
        } else {
            $sql = "INSERT INTO " . DB_PREFIX . "ocfilter_option_value SET \n                           `option_id` = '" . (int) $option_id . "',\n\t\t\t\t\t\t   `keyword` = '" . $this->db->escape($_obfuscated_0D3F303F303E400339342406210408053128145C3B0111_) . "'\n\t\t\t\t\t\t   ";
        }
        $this->query($sql);
        $option_value_id = $this->db->getLastId();
        if ($this->hasNeoSeoFilter) {
            $sql = "DELETE FROM `" . DB_PREFIX . "filter_option_value_description` WHERE option_id = '" . (int) $option_value_id . "'";
        } else {
            $sql = "DELETE FROM `" . DB_PREFIX . "ocfilter_option_value_description` WHERE option_id = '" . (int) $option_value_id . "'";
        }
        $this->query($sql);
        foreach ($this->languages as $language_code => $language_id) {
            if ($this->hasNeoSeoFilter) {
                $sql = "INSERT INTO " . DB_PREFIX . "filter_option_value_description SET \n\t\t\t\t\t\t\t   option_id = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t   option_value_id = '" . (int) $option_value_id . "', \n\t\t\t\t\t\t\t   language_id = '" . (int) $language_id . "', \n\t\t\t\t\t\t\t   name = '" . $this->quote($this->db->escape($optionValueNames[$language_id])) . "'\n\t\t\t\t\t\t\t   ";
            } else {
                $sql = "INSERT INTO " . DB_PREFIX . "ocfilter_option_value_description SET \n\t\t\t\t\t\t\t   option_id = '" . (int) $option_id . "', \n\t\t\t\t\t\t\t   value_id = '" . (int) $option_value_id . "', \n\t\t\t\t\t\t\t   language_id = '" . (int) $language_id . "', \n\t\t\t\t\t\t\t   name = '" . $this->quote($this->db->escape($optionValueNames[$language_id])) . "'\n\t\t\t\t\t\t\t   ";
            }
            $this->query($sql);
        }
        return $option_value_id;
    }
    private function removableProduct($last_available)
    {

        $now = new DateTime();
        $last_available = new DateTime($last_available);
        if ($last_available->add(new DateInterval("P30D")) < $now) {
            return true;
        }
        return false;
    }
    private function makeProductUnavailable($product_id)
    {

        $sql = "UPDATE " . DB_PREFIX . "product SET quantity = '0' WHERE product_id = '" . (int) $product_id . "'";
        $this->query($sql);
    }
    private function bindProduct($product_id, $brain_product_id, $warranty)
    {

        $sql = "INSERT INTO " . DB_PREFIX . "product_to_brain_product SET product_id = '" . (int) $product_id . "', brain_product_id = '" . (int) $brain_product_id . "', warranty = '" . (int) $warranty . "', last_available = NOW()";
        $this->query($sql);
    }
    private function getProductIdByBrainProductId($brain_product_id)
    {

        $sql = "SELECT product_id FROM " . DB_PREFIX . "product_to_brain_product WHERE brain_product_id = '" . (int) $brain_product_id . "'";
        $query = $this->query($sql);
        if (!$query->num_rows) {
            return 0;
        }
        return $query->row["product_id"];
    }

    private function getProductIdbySKUoModel($sku)
    {

        $sql = "SELECT product_id FROM " . DB_PREFIX . "product WHERE sku = '" . $this->db->escape($sku) . "' OR model = '" . $this->db->escape($sku) . "'";
        $query = $this->query($sql);
        if (!$query->num_rows) {
            return NULL;
        }
        return $query->row["product_id"];
    }
    private function getParentCategoryIds($category_id)
    {

        if (isset($this->parent_categories[$category_id])) {
            return $this->parent_categories[$category_id];
        }
        $sql = "SELECT path_id FROM " . DB_PREFIX . "category_path WHERE category_id = '" . (int) $category_id . "'";
        $query = $this->query($sql);
        $_obfuscated_0D2A2E13331A301A15293E0E0422301C3819313D361501_ = [];
        foreach ($query->rows as $row) {
            $_obfuscated_0D2A2E13331A301A15293E0E0422301C3819313D361501_[] = $row["path_id"];
        }
        $this->parent_categories[$category_id] = $_obfuscated_0D2A2E13331A301A15293E0E0422301C3819313D361501_;
        return $this->parent_categories[$category_id];
    }
    private function clear($string, $replace = "")
    {

        $string = htmlspecialchars_decode($string, ENT_QUOTES);
        $string = strip_tags(html_entity_decode($string, ENT_QUOTES, "UTF-8"));
        if ($replace) {
            $string = preg_replace("!\\" . $replace . "{2,}!si", $replace, $string);
            $string = trim($string, $replace);
        } else {
            $string = trim($string);
        }
        return $string;
    }
    private function quote($value)
    {

        return str_replace("\"", "&quot;", $value);
    }
	private function query($sql)
	{
		//$this->debugLog($sql);
    $timeout = (int)$this->config->get('neoseo_brainapi_connect_timeout');

    // якщо драйвер без getError — просто виконуємо
    if (!method_exists($this->db, 'getError')) {
        return $this->db->query($sql);
    }

    for ($try = 1; $try <= 3; $try++) {

        $result = $this->db->query($sql);
        $error  = $this->db->getError();

        if (!$error) {
            return $result;
        }else{$this->debugLog($error);}

        if (strpos($error, 'server has gone away') !== false) {

            
            sleep($timeout);

            $db = new DB(
                DB_DRIVER,
                DB_HOSTNAME,
                DB_USERNAME,
                DB_PASSWORD,
                DB_DATABASE,
                DB_PORT
            );

            // КРИТИЧНО: оновлюємо і registry, і властивість
            $this->registry->set('db', $db);
            $this->db = $db;

            continue;
        }

        // будь-яка інша помилка — не retry
        break;
    }

    return $result ?? false;
}

    public function unbindProduct($product_id)
    {

        $sql = "DELETE FROM " . DB_PREFIX . "product_to_brain_product WHERE product_id = '" . (int) $product_id . "'";
        $this->query($sql);
    }
    public function deleteCategories($data = [])
    {
 
        if ($data) {
            if (isset($data["del_cat_prod"]) && !empty($data["del_cat_prod"])) {
                foreach ($data["del_cat_prod"] as $del_cat_prod_key => $nothing) {
                    $query = $this->query("SELECT product_id FROM " . DB_PREFIX . "product_to_category WHERE category_id = '" . (int) $del_cat_prod_key . "'");
                    if (isset($query->row["product_id"]) && $query->row["product_id"]) {
                        $this->_obfuscated_FFB2BBA9B1BFB2B08690A5BDA4ADBB919F87958B889D91_($query->row["product_id"]);
                    }
                }
            }
            if (isset($data["del_cat"]) && !empty($data["del_cat"])) {
                foreach ($data["del_cat"] as $del_cat_key => $nothing) {
                    $this->deleteStoreCatgoryByID($del_cat_key);
                }
            }
            if (isset($data["del_subs_prod"]) && !empty($data["del_subs_prod"])) {
                foreach ($data["del_subs_prod"] as $del_subs_prod_key => $nothing) {
                    $query = $this->query("SELECT DISTINCT p2c.product_id FROM " . DB_PREFIX . "category_path cp LEFT JOIN " . DB_PREFIX . "product_to_category p2c ON(cp.category_id = p2c.category_id) WHERE cp.path_id = " . (int) $del_subs_prod_key . " AND p2c.product_id IS NOT NULL");
                    foreach ($query->rows as $result) {
                        $this->_obfuscated_FFB2BBA9B1BFB2B08690A5BDA4ADBB919F87958B889D91_($result["product_id"]);
                    }
                }
            }
            if (isset($data["del_subs"]) && !empty($data["del_subs"])) {
                foreach ($data["del_subs"] as $del_subs_key => $nothing) {
                    $query = $this->query("SELECT category_id FROM " . DB_PREFIX . "category_path WHERE path_id = " . (int) $del_subs_key);
                    foreach ($query->rows as $result) {
                        $this->deleteStoreCatgoryByID($result["category_id"]);
                    }
                }
            }
        }
        return NULL;
    }
    protected function deleteStoreCatgoryByID($category_id)
    {

        $this->query("DELETE FROM " . DB_PREFIX . "category WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "category_description WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "category_path WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "category_filter WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "category_to_store WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "category_to_layout WHERE category_id = '" . (int) $category_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE category_id = '" . (int) $category_id . "'");
        $sql = "show tables like '" . DB_PREFIX . "seo_url'";
        $query = $this->query($sql);
        if (0 < $query->num_rows) {
            $this->query("DELETE FROM " . DB_PREFIX . "seo_url WHERE query = 'category_id=" . (int) $category_id . "'");
        }
        $sql = "show tables like '" . DB_PREFIX . "url_alias'";
        $query = $this->query($sql);
        if (0 < $query->num_rows) {
            $this->query("DELETE FROM " . DB_PREFIX . "url_alias WHERE query = 'category_id=" . (int) $category_id . "'");
        }
    }
    protected function _obfuscated_FFB2BBA9B1BFB2B08690A5BDA4ADBB919F87958B889D91_($product_id)
    {

        $this->query("DELETE FROM " . DB_PREFIX . "product WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_attribute WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_description WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_discount WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_filter WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_option WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_option_value WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_related WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_related WHERE related_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_reward WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_special WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_download WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_layout WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_to_store WHERE product_id = '" . (int) $product_id . "'");
        $this->query("DELETE FROM " . DB_PREFIX . "product_recurring WHERE product_id = " . (int) $product_id);
        $this->query("DELETE FROM " . DB_PREFIX . "review WHERE product_id = '" . (int) $product_id . "'");
        $sql = "show tables like '" . DB_PREFIX . "seo_url'";
        $query = $this->query($sql);
        if (0 < $query->num_rows) {
            $this->query("DELETE FROM " . DB_PREFIX . "seo_url WHERE query = 'product_id=" . (int) $product_id . "'");
        }
        $sql = "show tables like '" . DB_PREFIX . "url_alias'";
        $query = $this->query($sql);
        if (0 < $query->num_rows) {
            $this->query("DELETE FROM " . DB_PREFIX . "url_alias WHERE query = 'product_id=" . (int) $product_id . "'");
        }
    }
    public function syncProductImages()
    {

        if ($this->config->get("neoseo_brainapi_status") != 1) {
            $this->debugLog("Модуль отключен в настройках!");
            return false;
        }
        if (!trim($this->login) || !trim($this->password)) {
            $this->debugLog("В настройках модуля не указан логин и\\или пароль!");
            return false;
        }
        $products = $this->getProductsForUpdateImage();
        if (!$products) {
            $this->debugLog("Не найдены товары для добавления или обновления изображений!");
            return false;
        }
        $products_code = $products["products_code"];
        $products_info = $products["products_info"];
        foreach ($products_code as $brain_id => $product_id) {
            $product_image_data = $this->get("product_pictures/" . $brain_id);
            if (!$product_image_data) {
                $this->debugLog("Warning: Не найдены изображения для товара с ИД " . $product_id . "в системе Brain!");
            } else {
                $update_product = [];
                foreach ($product_image_data as $key => $images) {
                    $image_url = "";
                    if (isset($images["full_image"]) && strpos($images["full_image"], "no-photo") === false) {
                        $image_url = $images["full_image"];
                    } else if (isset($images["large_image"]) && strpos($images["large_image"], "no-photo") === false) {
                        $image_url = $images["large_image"];
                    } else if (isset($images["medium_image"]) && strpos($images["medium_image"], "no-photo") === false) {
                        $image_url = $images["medium_image"];
                    } else if (isset($images["small_image"]) && strpos($images["small_image"], "no-photo") === false) {
                        $image_url = $images["small_image"];
                    }
                    if (!$image_url) {
                    } else {
                        $update_product[$product_id][] = $image_url;
                    }
                }
                if (!$update_product) {
                } else {
                    foreach ($update_product as $product_id => $images) {
                        $this->updateProductMainImage($product_id, $products_info[$product_id], $images[0]);
                        if (1 < count($images)) {
                            $this->updateProductAdditionalImages($product_id, $products_info[$product_id], $images[0], $images);
                        } else {
                            $this->db->query("DELETE FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int) $product_id . "'");
                        }
                    }
                }
            }
        }
        return true;
    }
    public function getProductsForUpdateImage()
    {

        $products = [];
        $products_code = [];
        $products_info = [];
        $query = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "product` LIKE '" . $this->field_lookup_product_image_code . "';");
        if (!$query->num_rows) {
            $this->debugLog("Error: Указаное поле в настройках модуля " . $this->field_lookup_product_image_code . " не найдено в таблице " . DB_PREFIX . "product");
            return $products;
        }
        if ($this->add_product_images == 1) {
            $query = $this->db->query("SELECT p.product_id, p." . $this->field_lookup_product_image_code . ", pd.name, pd.name, p.sku, p.model  FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id=pd.product_id) WHERE pd.language_id = " . $this->config->get("config_language_id") . " AND (image = '' OR image IS NULL) AND " . $this->field_lookup_product_image_code . " != ''");
            if ($query->num_rows) {
                foreach ($query->rows as $row) {
                    $products_code[$row[$this->field_lookup_product_image_code]] = $row["product_id"];
                    $products_info[$row["product_id"]] = ["product_id" => $row["product_id"], "name" => $row["name"], "model" => $row["model"], "sku" => $row["sku"]];
                }
            }
        }
        if ($this->update_product_images == 1) {
            $query = $this->db->query("SELECT p.product_id, p." . $this->field_lookup_product_image_code . ", pd.name, pd.name, p.sku, p.model  FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id=pd.product_id)WHERE pd.language_id = " . $this->config->get("config_language_id") . " AND (image != '' OR image IS NOT NULL) AND " . $this->field_lookup_product_image_code . " != ''");
            if ($query->num_rows) {
                foreach ($query->rows as $row) {
                    $products_code[$row[$this->field_lookup_product_image_code]] = $row["product_id"];
                    $products_info[$row["product_id"]] = ["product_id" => $row["product_id"], "name" => $row["name"], "model" => $row["model"], "sku" => $row["sku"]];
                }
            }
        }
        if (!$products_code && !$products_info) {
            return $products;
        }
        $products = ["products_code" => $products_code, "products_info" => $products_info];
        return $products;
    }
    private function updateProductMainImage($product_id, $product_info, $image)
    {

        $image = (string) $image;
        if (!$image) {
            $this->debug("Обнаружено пустое изображение");
        }
        $file_name = isset($product_info[$this->name_product_image]) ? $product_info[$this->name_product_image] : $product_info["name"];
        $productFolder = $this->translit($file_name);
        $folder = $this->imageSubDir . $this->subdir_product_image . "/";
        $image = $folder . $this->saveImage(DIR_IMAGE . $folder, $productFolder, $image, $this->separate_product_image_folders, -1);
        $this->debugLog("Основное изображение товара с ИД " . $product_id . " - " . $image);
        $this->db->query("UPDATE `" . DB_PREFIX . "product` set image = '" . html_entity_decode($image, ENT_QUOTES, "UTF-8") . "' WHERE product_id = '" . (int) $product_id . "'");
    }
    public function updateProductAdditionalImages($product_id, $product_info, $main_image, $images)
    {

        $this->db->query("DELETE FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int) $product_id . "'");
        $sortOrder = 0;
        foreach ($images as $index => $image) {
            $image = (string) $image;
            if (!$image) {
                $this->debug("Обнаружено пустое изображение");
            } else if ($main_image == $image) {
            } else {
                $file_name = isset($product_info[$this->name_product_image]) ? $product_info[$this->name_product_image] : $product_info["name"];
                $productFolder = $this->translit($file_name);
                $folder = $this->imageSubDir . $this->subdir_product_image . "/";
                $image = $folder . $this->saveImage(DIR_IMAGE . $folder, $productFolder, $image, $this->separate_product_image_folders, $index);
                $sortOrder++;
                $this->debugLog("Дополнительное изображение товара с ИД " . $product_id . " - " . $image);
                $this->db->query("INSERT INTO " . DB_PREFIX . "product_image SET product_id = '" . (int) $product_id . "', image = '" . $this->db->escape(html_entity_decode($image, ENT_QUOTES, "UTF-8")) . "', sort_order = '" . (int) $sortOrder . "'");
            }
        }
    }
    public function saveImage($dir, $folder, $url, $is_subdir, $id = -1)
    {

        if (!is_dir($dir)) {
            $res = @mkdir($dir);
            if (!$res) {
                $this->debugLog("Ошибка создания каталога " . $dir);
                return false;
            }
        }
        if ($is_subdir == 1) {
            $dir = $dir . $folder . "/";
        }
        if (!is_dir($dir)) {
            $res = @mkdir($dir);
            if (!$res) {
                $this->debugLog("Ошибка создания каталога " . $dir);
                return false;
            }
        }
        $info = pathinfo($url);
        $extension = $info["extension"];
        $paramsPos = strpos($extension, "?");
        if ($paramsPos !== false) {
            $extension = substr($extension, 0, $paramsPos);
        }
        $file = $folder . "." . $extension;
        if (0 <= $id) {
            $file = $folder . "-" . $id . "." . $extension;
        }
        $path_file = $file;
        if ($is_subdir == 1) {
            $path_file = $folder . "/" . $file;
        }
        if (is_file($dir . $file) && $this->skip_update_isset_product_image == 1) {
            $this->debugLog("Пропускаем изображение, т.к. в каталоге " . $dir . " оно уже сохранено под именем " . $path_file);
            return $path_file;
        }
        $this->debugLog("Сохраняем изображение " . $url . " в каталоге " . $dir . " под именем " . $path_file);
        file_put_contents($dir . $file, $this->getUrl($url));
        return $path_file;
    }
    public function getUrl($url)
    {

        $_proxy = "";
        $url = str_replace("&amp;", "&", $url);
        $result = false;
        for ($i = 0; $i < 5; $i++) {
            sleep(2);
            try {
                $result = $this->_curl($url, $_proxy);
            } catch (Exception $e) {
                $this->debugLog("Скачивание ссылки " . $url . " закончилось ошибкой " . $i . " раз - " . $e->_obfuscated_FF88899EA5A08E82AB97A2B99DACA392B5B9AE88A8A481_());
                sleep(5);
            }
        }
        return $result;
    }
    public function _curl($url, $proxy = "", $connect_timeout = 5, $total_timeout = 60)
    {

        $user_agent = [];
        $user_agent[] = "Mozilla/5.0 (Macintosh; U; Intel Mac OS X 10_6_7; en-US) AppleWebKit/534.16 (KHTML, like Gecko) Chrome/10.0.648.205 Safari/534.16";
        $user_agent[] = "Mozilla/5.0 (X11; U; Linux i686 (x86_64); en-US; rv:1.8.1.6) Gecko/2007072300 Iceweasel/2.0.0.6 (Debian-2.0.0.6-0etch1+lenny1)";
        $user_agent[] = "Mozilla/5.0 (compatible; MSIE 9.0; Windows NT 6.1; Trident/5.0)";
        $user_agent[] = "Mozilla/5.0 (X11; U; Linux i686; cs-CZ; rv:1.7.12) Gecko/20050929";
        $user_agent[] = "Opera/9.80 (Windows NT 5.1; U; ru) Presto/2.9.168 Version/11.51";
        $user_agent[] = "Mozilla/5.0 (Windows; I; Windows NT 5.1; ru; rv:1.9.2.13) Gecko/20100101 Firefox/4.0";
        $user_agent[] = "Opera/9.80 (Windows NT 6.1; U; ru) Presto/2.8.131 Version/11.10";
        $user_agent[] = "Opera/9.80 (Macintosh; Intel Mac OS X 10.6.7; U; ru) Presto/2.8.131 Version/11.10";
        $user_agent[] = "Mozilla/5.0 (Macintosh; I; Intel Mac OS X 10_6_7; ru-ru) AppleWebKit/534.31+ (KHTML, like Gecko) Version/5.0.5 Safari/533.21.1";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_USERAGENT, $user_agent[array_rand($user_agent)]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connect_timeout);
        if ($proxy != "") {
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connect_timeout);
            curl_setopt($ch, CURLOPT_TIMEOUT, $total_timeout);
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5);
        }
        @curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        @curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        $html = curl_exec($ch);
        if ($html === false) {
            throw new Exception("Ошибка при скачивании: " . curl_error($ch));
        }
        curl_close($ch);
        return $html;
    }
    

    

}

?>