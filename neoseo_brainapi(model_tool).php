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
	protected int $brainMaxRequestsPerWindow = 3; // скільки запитів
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
    private const SID_CACHE_KEY = 'neoseo_brainapi_sid';
    private const SID_TTL = 1*3600;
    const URL = "https://api.brain.com.ua/";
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
    
	public function auth(): ?string
	{
	    // 1. якщо вже є SID у памʼяті
	    if (!empty($this->sid)) {
	        return $this->sid;
	    }

	    // 2. пробуємо штатний кеш OpenCart
	    $cached = $this->cache->get(self::SID_CACHE_KEY);
	    if (is_array($cached)) {
	        $sid  = $cached['sid'] ?? null;
	        $time = $cached['time'] ?? 0;

	        if ($sid && (time() - $time) < self::SID_TTL) {
	            $this->sid = $sid;
	            $this->debugLog('[CACHE] HIT (OC): brain_sid = ' . $sid);
	            return $this->sid;
	        }

	        $this->debugLog('[CACHE] OC cache expired');
	    } else {
	        $this->debugLog('[CACHE] OC cache miss');
	    }

	    // 3. запит нового SID
	    $this->debugLog('[AUTH] Requesting new SID from Brain API');

	    $authDetails = [
	        'login'    => $this->login,
	        'password' => md5($this->password),
	    ];

	    $ch = curl_init();
	    curl_setopt_array($ch, [
	        CURLOPT_URL            => 'https://api.brain.com.ua/auth',
	        CURLOPT_RETURNTRANSFER => true,
	        CURLOPT_POST           => true,
	        CURLOPT_POSTFIELDS     => http_build_query($authDetails),
	        CURLOPT_CONNECTTIMEOUT => 10,
	        CURLOPT_TIMEOUT        => 30,
	    ]);

	    $response = curl_exec($ch);
	    curl_close($ch);

	    $this->debugLog('[AUTH] Raw response: ' . $response);

	    $decoded = json_decode($response, true);
	    if (!$decoded || !isset($decoded['result'])) {
	        $this->debugLog('[AUTH] Failed to get SID. Decoded: ' . print_r($decoded, true));
	        return null;
	    }

	    $this->sid = $decoded['result'];
	    $this->debugLog('[AUTH] New SID received: ' . $this->sid);

	    // 4. кладемо у штатний кеш OpenCart
	    $this->cache->set(self::SID_CACHE_KEY, [
	        'sid'  => $this->sid,
	        'time' => time(),
	    ]);

	    $this->debugLog('[CACHE] STORE OK (OC): ' . self::SID_CACHE_KEY);

	    return $this->sid;
	}

	private function _get(string $path, array $params = [])
	{
	    $this->throttleBrainApi();

	    $this->query("SET NAMES utf8");

	    $paramsString = $params ? '&' . http_build_query($params) : '';
	    $url = "https://api.brain.com.ua/{$path}?{$paramsString}";

	    $this->debugLog(
	        "BrainAPI request #" . self::$brainRequestCount . ": " . $url
	    );

	    $ch = curl_init();
	    curl_setopt_array($ch, [
	        CURLOPT_URL            => $url,
	        CURLOPT_RETURNTRANSFER => true,
	        CURLOPT_CONNECTTIMEOUT => 10,
	        CURLOPT_TIMEOUT        => 30,
	    ]);

	    $response   = curl_exec($ch);
	    $httpCode   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	    curl_close($ch);

	    if ($httpCode !== 200 || !$response) {
	        $this->debugLog("BrainAPI HTTP error {$httpCode}: {$url}");

	        if ($httpCode === 429) {
	            $this->debugLog("[BrainAPI] 429 Too Many Requests → backoff 2s");
	            sleep(2);
	            self::$brainRequestCount = 0;
	            self::$brainWindowStart  = microtime(true);
	        }

	        return ['status' => 'error', 'error_code' => 'http:' . $httpCode];
	    }

	    $decoded = json_decode($response, true);

	    if (!is_array($decoded)) {
	        $this->debugLog("BrainAPI decode failed: {$response}");
	        return ['status' => 'error'];
	    }

	    if (empty($decoded['status'])) {
	        $errorCode = (int)($decoded['error_code'] ?? 0);

	        $this->debugLog(
	            "BrainAPI Error {$errorCode}: " . ($decoded['error_message'] ?? 'unknown')
	        );

	        // 🔴 SID протух / невалідний
	        if (in_array($errorCode, [4, 5], true)) {
	            $this->resetSid();
	        }

	        return ['status' => 'error', 'error_code' => $errorCode];
	    }

	    return $decoded['result'] ?? ['status' => 'error'];
	}

	private function get(string $path, array $params = [])
	{
	    $timeout = (int)$this->config->get('neoseo_brainapi_connect_timeout');
	    $try = 0;

	    while ($try <= 20) {

	        if (!$this->auth()) {
	            $this->debugLog('Авторизация не выполнена');
	            return false;
	        }

	        $response = $this->_get($path . '/' . $this->sid, $params);

	        // 503 → retry
	        if (
	            is_array($response) &&
	            ($response['error_code'] ?? null) === 'http:503'
	        ) {
	            $this->debugLog('Ошибка 503 → retry');
	            sleep($timeout);
	            $try++;
	            continue;
	        }

	        // SID error → очистили кеш → повтор auth
	        if (
	            is_array($response) &&
	            in_array((int)($response['error_code'] ?? 0), [4, 5], true)
	        ) {
	            $this->debugLog('SID invalid → re-auth');
	            $try++;
	            continue;
	        }

	        return $response;
	    }

	    $this->debugLog('Аварийное завершение синхронизации (503 loop)');
	    return false;
	}

	private function getRaw(string $path, array $params = [])
	{
	    if (!$this->auth()) {
	        $this->debugLog('Авторизация не выполнена');
	        return false;
	    }

	    $this->throttleBrainApi();

	    $paramsString = $params ? '&' . http_build_query($params) : '';
	    $url = "https://api.brain.com.ua/{$path}/{$this->sid}?{$paramsString}";

	    $this->debugLog("BrainAPI RAW request: {$url}");

	    $ch = curl_init();
	    curl_setopt_array($ch, [
	        CURLOPT_URL            => $url,
	        CURLOPT_RETURNTRANSFER => true,
	        CURLOPT_CONNECTTIMEOUT => 10,
	        CURLOPT_TIMEOUT        => 30,
	    ]);

	    $response = curl_exec($ch);
	    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	    curl_close($ch);

	    if ($httpCode !== 200 || !$response) {
	        $this->debugLog("BrainAPI RAW HTTP error {$httpCode}");
	        return false;
	    }

	    $decoded = json_decode($response, true);

	    if (!is_array($decoded)) {
	        $this->debugLog("BrainAPI RAW decode failed: {$response}");
	        return false;
	    }

	    if (isset($decoded['error_code']) && in_array((int)$decoded['error_code'], [4, 5], true)) {
	        $this->debugLog("BrainAPI RAW SID invalid ({$decoded['error_code']})");
	        $this->resetSid();
	        return false;
	    }

	    return $decoded;
	}

	private function resetSid(): void
	{
	    $this->debugLog('[AUTH] Reset SID & cache');

	    $this->sid = null;
	    $this->cache->delete(self::SID_CACHE_KEY);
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
		//$this->debugLog("debuger start");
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


//JSON IMPORT START

	/**
	 * Повертає category_id по brain_category_id напряму з бази
	 *
	 * @param int $brain_category_id
	 * @return int|null
	 */
	public function getCategoryIdByBrainCategory(int $brain_category_id): ?int
	{
	    $query = $this->db->query("
	        SELECT category_id
	        FROM " . DB_PREFIX . "brain_category
	        WHERE brain_category_id = " . (int)$brain_category_id . "
	        LIMIT 1
	    ");

	    if (!empty($query->row['category_id'])) {
	        return (int)$query->row['category_id'];
	    }

	    return null;
	}

	/**
	 * Fetch all Brain pricelists (JSON, full=0),
	 * convert big JSON files to JSONL using existing converter,
	 * and append results into DIR_LOGS/price.jsonl
	 */
	public function fetchAllPricelistsToJsonl(): void
	{
	    $targetIds = [
	        13, 14, 29, 44, 45, 46, 48, 50, 54, 55, 57,
	        6495, 8981, 9152, 24917, 37632, 37879,
	        50773, 33988722, 8948
	    ];

	    if (!is_dir(DIR_LOGS)) {
	        @mkdir(DIR_LOGS, 0775, true);
	    }

	    $finalJsonl = DIR_LOGS . 'price.jsonl';

	    foreach ($targetIds as $targetId) {

	        $this->debugLog("[PRICE] Request pricelist URL for targetID={$targetId}");

			$response = $this->getRaw(
			    "pricelists/{$targetId}/json",
			    [
			        'full' => 0,
			        'lang' => 'ua'
			    ]
			);

			if (!$response || empty($response['url'])) {
			    $this->debugLog("[PRICE] Failed to get pricelist URL for targetID={$targetId}");
			    continue;
			}

			$priceUrl = $response['url'];

	        $tmpJson  = DIR_LOGS . "price_{$targetId}.json";
	        $tmpJsonl = DIR_LOGS . "price_{$targetId}.jsonl";

	        $this->debugLog("[PRICE] Downloading JSON pricelist: {$priceUrl}");

	        // --- Streaming download of big JSON file
	        $in  = fopen($priceUrl, 'r');
	        $out = fopen($tmpJson, 'w');

	        if (!$in || !$out) {
	            $this->debugLog("[PRICE] Cannot open stream for targetID={$targetId}");
	            @fclose($in);
	            @fclose($out);
	            continue;
	        }

	        while (!feof($in)) {
	            $chunk = fread($in, 1024 * 1024); // 1MB
	            if ($chunk === false) {
	                break;
	            }
	            fwrite($out, $chunk);
	        }

	        fclose($in);
	        fclose($out);

	        $this->debugLog("[PRICE] Converting JSON → JSONL for targetID={$targetId}");

	        // --- Convert big JSON to JSON Lines using existing logic
	        try {
	            $this->convertBigJsonToJsonLines($tmpJson, $tmpJsonl);
	        } catch (\Throwable $e) {
	            $this->debugLog(
	                "[PRICE] Convert failed for targetID={$targetId}: " . $e->getMessage()
	            );
	            @unlink($tmpJson);
	            continue;
	        }

	        // --- Append to final JSONL
	        $this->debugLog("[PRICE] Appending JSONL to final file");

	        $src = fopen($tmpJsonl, 'r');
	        $dst = fopen($finalJsonl, 'ab');

	        if ($src && $dst) {
	            while (!feof($src)) {
	                $line = fgets($src);
	                if ($line !== false) {
	                    fwrite($dst, $line);
	                }
	            }
	        }

	        fclose($src);
	        fclose($dst);

	        // --- Cleanup
	        @unlink($tmpJson);
	        @unlink($tmpJsonl);

	        $this->debugLog("[PRICE] Done targetID={$targetId}");
	    }

	    $this->debugLog("[PRICE] All pricelists processed → {$finalJsonl}");
	}


	public function convertBigJsonToJsonLines(string $inputFile, string $outputFile): bool
	{
	    $in  = fopen($inputFile, 'r');
	    $out = fopen($outputFile, 'w');

	    if (!$in || !$out) {
	        throw new \RuntimeException('Cannot open input or output file');
	    }

	    $buffer = '';
	    $level = 0;
	    $inString = false;
	    $escape = false;
	    $started = false; // чи ми вже всередині об'єкта товару

	    while (!feof($in)) {
	        $chunk = fread($in, 1024 * 1024); // 1MB
	        if ($chunk === false || $chunk === '') {
	            break;
	        }

	        $len = strlen($chunk);
	        for ($i = 0; $i < $len; $i++) {
	            $ch = $chunk[$i];

	            // Обробка рядків та escape
	            if ($inString) {
	                if ($escape) {
	                    $escape = false;
	                } elseif ($ch === '\\') {
	                    $escape = true;
	                } elseif ($ch === '"') {
	                    $inString = false;
	                }
	            } else {
	                if ($ch === '"') {
	                    $inString = true;
	                }
	            }

	            // Рахуємо фігурні дужки ТІЛЬКИ якщо не в рядку
	            if (!$inString) {
	                if ($ch === '{') {
	                    $level++;

	                    // Рівень 2 = початок об'єкта товару:
	                    // { "23": {  <-- оце воно
	                    if ($level === 2) {
	                        $buffer = '{';
	                        $started = true;
	                        continue; // не додаємо цей { вдруге
	                    }
	                } elseif ($ch === '}') {
	                    if ($level === 2 && $started) {
	                        // Кінець об'єкта товару
	                        $buffer .= '}';
	                        fwrite($out, $buffer . PHP_EOL);

	                        $buffer = '';
	                        $started = false;
	                        $level--;
	                        continue;
	                    }
	                    $level--;
	                }
	            }

	            if ($started) {
	                $buffer .= $ch;
	            }
	        }
	    }

	    fclose($in);
	    fclose($out);

	    return true;
	}

public function syncProductsFromJsonLines(string $filePath = "")
{
    if (!$filePath) { 
        $filePath = DIR_LOGS . 'price.jsonl'; 
    }

    $this->debugLog('Start syncProductsFromJsonLines: ' . $filePath);

    if (!is_file($filePath)) {
        $this->debugLog('File not found: ' . $filePath);
        return;
    }
	
    $handle = fopen($filePath, 'r');
    if (!$handle) {
        $this->debugLog('Cannot open file: ' . $filePath);
        return;
    }

    $i = 0;
	
	
	//$this->debugLog('Start reading file: ' . $filePath);
	
    while (($line = fgets($handle)) !== false) {
        $i++;

        $line = trim($line);
        if ($line === '') {
            continue;
        }
		
		//$this->debugLog('reading line: ' . $line);
    
		$product = json_decode($line, true);
        if (!is_array($product) || empty($product['ProductID'])) {
            $this->debugLog('[JSON][ERROR] Invalid JSON at line ' . $i);
            continue;
        }

        $brain_product_id = (int)$product['ProductID'];

        // ---- СТОК ----
        $available = (int)($product['Available'] ?? 0);
        $stock_status_id = $available ? 7 : 5; // 7 = в наявності, 5 = нема
        $in_stock = ($stock_status_id === 7);

        // ---- ЦІНА ----
        $price = max(
            (float)($product['RetailPrice'] ?? 0),
            (float)($product['RecommendedPrice'] ?? 0)
        );

        if ($price < 50 && !empty($product['PriceUSD'])) {
            $price = (int)((float)$product['PriceUSD'] * 43)*2; // заміни на свій курс
        }
		//$this->debugLog('before findOrCreateManufacturer: ' . $product['Vendor']);
        // ---- ВИРОБНИК ----
        // Тут бажано використовувати твій findOrCreateManufacturerByBrain(...)
$manufacturer_id = $this->findOrCreateManufacturer(
    (string)($product['Vendor'] ?? ''),
    (int)($product['VendorID'] ?? 0)
);

        // ---- КАТЕГОРІЯ (ГАРАНТОВАНО ОТРИМУЄМО ID) ----
        $category_id = $this->getOrCreateCategoryByBrain(
            (int)($product['CategoryID'] ?? 0),
            (string)($product['CategoryName'] ?? '')
        );

        if ($category_id <= 0) {
            $this->debugLog('[Product][ERROR] Cannot resolve category for product ' . $brain_product_id);
            continue;
        }

        // ---- ПЕРЕВІРКА ЛІНКУ ТОВАР ↔ BRAIN ----
        $link = $this->query("
            SELECT product_id
            FROM pdp_product_to_brain_product
            WHERE brain_product_id = " . (int)$brain_product_id . "
            LIMIT 1
        ");

        /* ================= UPDATE ================= */
        if (!empty($link->row['product_id'])) {

            $product_id = (int)$link->row['product_id'];

            $this->query("
                UPDATE " . DB_PREFIX . "product SET
                    model = '" . $this->db->escape($product['Article'] ?? '') . "',
                    mpn = '" . $this->db->escape($product['Code'] ?? '') . "',
                    price = '" . (float)$price . "',
                    quantity = 100,
                    manufacturer_id = " . (int)$manufacturer_id . ",
                    status = 1,
                    stock_status_id = " . (int)$stock_status_id . ",
                    date_modified = NOW()
                WHERE product_id = " . (int)$product_id . "
            ");

            foreach ($this->languages as $language_id) {
                $this->query("
                    UPDATE " . DB_PREFIX . "product_description SET
                        pc_description = '" . $this->db->escape($product['Description'] ?? '') . "',
                        name = '" . $this->db->escape($product['Name'] ?? '') . "',
                        meta_title = '" . $this->db->escape($product['Name'] ?? '') . "',
                        meta_keyword = '" . $this->db->escape($product['Name'] ?? '') . "'
                    WHERE product_id = " . (int)$product_id . "
                      AND language_id = " . (int)$language_id . "
                ");
            }

            // Гарантуємо прив’язку до категорії
            $this->ensureProductCategory($product_id, $category_id);

            $this->query("
                UPDATE pdp_product_to_brain_product SET
                    warranty = '" . (int)($product['Warranty'] ?? 0) . "',
                    last_available = NOW(),
                    details_added = NOW()
                WHERE brain_product_id = " . (int)$brain_product_id . "
            ");

        /* ================= INSERT ================= */
        } else {

            if (!$in_stock) {
                $this->debugLog('[Product][SKIP INSERT] productID=' . $brain_product_id . ' not in stock');
                continue;
            }

            $product_id = $this->addProduct([
                'model'            => $product['Article'] ?? '',
                'mpn'              => $product['Code'] ?? '',
                'ean'              => '',
                'weight'           => 0,
                'price'            => (float)$price,
                'quantity'         => 100,
                'manufacturer_id'  => (int)$manufacturer_id,
                'image'            => '',
                'name'             => $product['Name'] ?? '',
                'meta_description' => $product['Description'] ?? '',
                'stock_status_id'  => (int)$stock_status_id,
                'category_id'      => (int)$category_id
            ]);

            if ($product_id) {

                // Гарантуємо прив’язку до категорії
                $this->ensureProductCategory($product_id, $category_id);

                $this->query("
                    INSERT INTO pdp_product_to_brain_product SET
                        product_id = " . (int)$product_id . ",
                        brain_product_id = " . (int)$brain_product_id . ",
                        warranty = '" . (int)($product['Warranty'] ?? 0) . "',
                        last_available = NOW(),
                        details_added = NOW()
                ");
            }
        }

        if (($i % 1000) === 0) {
            $this->debugLog('Processed ' . $i . ' products...');
        }
    }

    fclose($handle);

    $this->debugLog('Finish syncProductsFromJsonLines. Total lines: ' . $i);
}




	public function syncProductsFromJSON()
	{
		$jsonFilePath = DIR_LOGS."price.json";
	    $this->debugLog('Start syncProductsFromJSON: ' . $jsonFilePath);

	    if (!is_file($jsonFilePath)) {
	        $this->debugLog('JSON file not found: ' . $jsonFilePath);
	        return;
	    }

	    $jsonlFilePath = DIR_LOGS. 'price.jsonl';

	    // 1) Конвертація у JSON Lines
	    $this->debugLog('Converting JSON to JSON Lines...');
	    $this->convertBigJsonToJsonLines($jsonFilePath, $jsonlFilePath);
	    $this->debugLog('Conversion finished: ' . $jsonlFilePath);

	    // 2) Імпорт з JSON Lines
	    $this->debugLog('Start import from JSON Lines...');
	    $this->syncProductsFromJsonLines($jsonlFilePath);

	    $this->debugLog('Finish syncProductsFromJSON');
	}
//JSON IMPORT END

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

	private function prepareProductImage(array $product, int $product_id): string
	{
	    $this->debugLog('[Brain][Image] Queue prepare image for product_id=' . $product_id);

	    if ($product_id <= 0) {
	        $this->debugLog('[Brain][Image][SKIP] Invalid product_id');
	        return '';
	    }

	    $image_url = '';

	    if (!empty($product['full_image']) && strpos($product['full_image'], 'no-photo-api') === false) {
	        $image_url = $product['full_image'];
	    } elseif (!empty($product['medium_image']) && strpos($product['medium_image'], 'no-photo-api') === false) {
	        $image_url = $product['medium_image'];
	    }

	    if (!$image_url) {
	        $this->debugLog('[Brain][Image][SKIP] No valid image URL');
	        return '';
	    }

	    // slug з назви
	    $slug = $this->translit($product['name']);

	    $targetDir  = 'catalog/products/';
	    $targetName = 'product-' . $product_id . '-' . $slug; // БЕЗ розширення

	    try {
	        // Записуємо задачу в чергу
	        $this->db->query("
	            INSERT INTO pdp_image_queue
	            SET
	                product_id = " . (int)$product_id . ",
	                source_url = '" . $this->db->escape($image_url) . "',
	                target_dir = '" . $this->db->escape($targetDir) . "',
	                target_name = '" . $this->db->escape($targetName) . "',
	                status = 'pending',
	                created_at = NOW()
	        ");

	        $this->debugLog('[Brain][Image][QUEUE] Added to queue (webp): ' . $image_url);

	        // Повертаємо шлях до майбутнього .webp файлу
	        return $targetDir . $targetName . '.webp';

	    } catch (\Throwable $e) {
	        $this->debugLog('[Brain][Image][ERROR] ' . $e->getMessage());
	        return '';
	    }
	}

	private function getStockStatusId(array $product): int
	{
	    if (empty($product['available']) || !is_array($product['available'])) {
	        return 5; // немає в наявності
	    }

	    foreach ($product['available'] as $qty) {
	        if ((int)$qty > 0) {
	            return 7; // в наявності
	        }
	    }

	    return 5; // немає в наявності
	}

	private function isInStock(array $product): bool
	{
	    return $this->getStockStatusId($product) === 7;
	}

	private function getManufacturerIdByBrainVendor(int $brain_vendor_id): int
	{
	    // 1. пробуємо знайти існуючий звʼязок
	    $query = $this->query("
	        SELECT manufacturer_id
	        FROM pdp_manufacturer_to_brain_vendor
	        WHERE brain_vendor_id = " . (int)$brain_vendor_id . "
	        LIMIT 1
	    ");

	    if (!empty($query->row['manufacturer_id'])) {
	        return (int)$query->row['manufacturer_id'];
	    }

	    // 2. якщо нема — запускаємо синхронізацію виробників
	    $this->debugLog(
	        "Виробника для brain_vendor_id={$brain_vendor_id} не знайдено. Запускаємо syncManufacturer()"
	    );

	    $this->syncManufacturer();

	    // 3. пробуємо знайти ще раз після синку
	    $query = $this->query("
	        SELECT manufacturer_id
	        FROM pdp_manufacturer_to_brain_vendor
	        WHERE brain_vendor_id = " . (int)$brain_vendor_id . "
	        LIMIT 1
	    ");

	    if (!empty($query->row['manufacturer_id'])) {
	        return (int)$query->row['manufacturer_id'];
	    }

	    // 4. якщо навіть після sync не зʼявився — логічна помилка
	    $this->debugLog(
	        "❌ Помилка: виробник Brain vendor_id={$brain_vendor_id} відсутній навіть після syncManufacturer()"
	    );

	    return 0;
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

public function findOrCreateManufacturer(string $name, int $brain_vendor_id): int
{
    $name = trim($name);
	//$this->debugLog('findOrCreateManufacturer: ' . $name);
    // 1. Спочатку шукаємо по brain_vendor_id
    if ($brain_vendor_id > 0) {
        $q = $this->db->query("
            SELECT manufacturer_id
            FROM " . DB_PREFIX . "manufacturer_to_brain_vendor
            WHERE brain_vendor_id = " . (int)$brain_vendor_id . "
            LIMIT 1
        ");

        if (!empty($q->row['manufacturer_id'])) {
            return (int)$q->row['manufacturer_id'];
        }
    }

    // 2. Якщо не знайшли по brain_vendor_id — шукаємо по імені
if ($name !== '') {

    $q = $this->db->query("
        SELECT manufacturer_id
        FROM " . DB_PREFIX . "manufacturer
        WHERE name COLLATE utf8_general_ci = '" . $this->db->escape($name) . "'
        LIMIT 1
    ");

    if (!empty($q->row['manufacturer_id'])) {

        $manufacturer_id = (int)$q->row['manufacturer_id'];

        // 2.1 Якщо є brain_vendor_id — долінковуємо
        if ($brain_vendor_id > 0) {

            $link = $this->db->query("
                SELECT manufacturer_id
                FROM " . DB_PREFIX . "manufacturer_to_brain_vendor
                WHERE manufacturer_id = " . (int)$manufacturer_id . "
                  AND brain_vendor_id = " . (int)$brain_vendor_id . "
                LIMIT 1
            ");

            if (empty($link->row)) {
                $this->db->query("
                    INSERT INTO " . DB_PREFIX . "manufacturer_to_brain_vendor SET
                        manufacturer_id = " . (int)$manufacturer_id . ",
                        brain_vendor_id = " . (int)$brain_vendor_id . "
                ");
            }
        }

        return $manufacturer_id;
    }
}


    // 3. Якщо не знайшли — створюємо нового
    if ($name === '') {
        return 0; // нема імені — нема що створювати
    }

    $this->db->query("
        INSERT INTO " . DB_PREFIX . "manufacturer SET
            name = '" . $this->db->escape($name) . "',
            sort_order = 0
    ");

    $manufacturer_id = (int)$this->db->getLastId();

    if (!$manufacturer_id) {
        return 0;
    }

    // 4. manufacturer_description (для всіх мов)
    foreach ($this->languages as $language_id) {
        $this->db->query("
            INSERT INTO " . DB_PREFIX . "manufacturer_description SET
                manufacturer_id = " . (int)$manufacturer_id . ",
                language_id = " . (int)$language_id . ",
                name = '" . $this->db->escape($name) . "',
                description = ''
        ");
    }

    // 5. manufacturer_to_store
    $this->db->query("
        INSERT INTO " . DB_PREFIX . "manufacturer_to_store SET
            manufacturer_id = " . (int)$manufacturer_id . ",
            store_id = 0
    ");

    // 6. manufacturer_to_brain_vendor
    if ($brain_vendor_id > 0) {
        $this->db->query("
            INSERT INTO " . DB_PREFIX . "manufacturer_to_brain_vendor SET
                manufacturer_id = " . (int)$manufacturer_id . ",
                brain_vendor_id = " . (int)$brain_vendor_id . "
        ");
    }

    $this->debugLog('[Manufacturer][ADD] Created manufacturer "' . $name . '" (ID=' . $manufacturer_id . ', brain_vendor_id=' . $brain_vendor_id . ')');

    return $manufacturer_id;
}


	public function syncProducts()
	{
	    $this->debugLog('Start syncProducts');

	    $categories = $this->query("
	        SELECT brain_category_id, category_id
	        FROM pdp_brain_category
	        WHERE sync = 1
	          AND category_id > 0
	    ");

	    if (!$categories->rows) {
	        return;
	    }

	    foreach ($categories->rows as $cat) {

	        $brain_category_id = (int)$cat['brain_category_id'];
	        $category_id       = (int)$cat['category_id'];

	        $products = $this->getProducts($brain_category_id);
	        if (!$products) {
	            continue;
	        }

	        foreach ($products as $product) {

				// архівні ігноруємо повністю
				if ((int)$product['is_archive'] === 1) {
				    $this->debugLog('[Brain][Product] Skip archive productID=' . $product['productID']);
				    continue;
				}
				//$stock_status_id = $this->getStockStatusId($product);
				//$in_stock = ($stock_status_id === 7);

	            $brain_product_id = (int)$product['productID'];

	            // ---------- ЦІНА ----------
	            $price = max(
	                (float)$product['retail_price_uah'],
	                (float)$product['recommendable_price']
	            );

	            if ($price < 50) {
	                $price = ((float)$product['price']*43) * 2;
	            }

	            // ---------- ВИРОБНИК ----------
	            $manufacturer_id = $this->getManufacturerIdByBrainVendor((int)$product['vendorID']);

	            // ---------- ПЕРЕВІРКА ----------
	            $link = $this->query("
	                SELECT product_id
	                FROM pdp_product_to_brain_product
	                WHERE brain_product_id = " . $brain_product_id . "
	                LIMIT 1
	            ");

	            /* ================= UPDATE ================= */
	            if (!empty($link->row['product_id'])) {

	                $product_id = (int)$link->row['product_id'];

					$this->ensureProductIntegrity($product_id, $product, $category_id, $manufacturer_id, $price);


	                $this->query("
	                    UPDATE " . DB_PREFIX . "product SET
	                        model = '" . $this->db->escape($product['articul']) . "',
	                        mpn = '" . $this->db->escape($product['product_code']) . "',
	                        ean = '" . $this->db->escape($product['EAN']) . "',
	                        weight = '" . (float)$product['weight'] . "',
	                        price = '" . (float)$price . "',
	                        quantity = '" . (int)$product['quantity_package_sale'] . "',
	                        manufacturer_id = " . (int)$manufacturer_id . ",
	                        status = 0,
	                        stock_status_id = 5,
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

					//$image = $this->prepareProductImage($product,$product_id);
	                $product_id = $this->addProduct([
	                    'model'           => $product['articul'],
	                    'mpn'             => $product['product_code'],
	                    'ean'             => $product['EAN'],
	                    'weight'          => (float)$product['weight'],
	                    'price'           => (float)$price,
	                    'quantity'        => (int)$product['quantity_package_sale'],
	                    'manufacturer_id' => $manufacturer_id,
	                    //'image'           => $image,
	                    'name'            => $product['name'],
	                    'meta_description'=> $product['brief_description'],
	                    'stock_status_id' => 5,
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

	    $this->debugLog('Finish syncProducts');
	}

protected function ensureProductIntegrity($product_id, $product, $category_id, $manufacturer_id, $price)
{
    // 1. product
    $q = $this->query("SELECT product_id FROM " . DB_PREFIX . "product WHERE product_id = " . (int)$product_id . " LIMIT 1");
    if (!$q->num_rows) {
        $this->query("
            INSERT INTO " . DB_PREFIX . "product SET
                product_id = " . (int)$product_id . ",
                model = '" . $this->db->escape($product['articul']) . "',
                mpn = '" . $this->db->escape($product['product_code']) . "',
                ean = '" . $this->db->escape($product['EAN']) . "',
                weight = '" . (float)$product['weight'] . "',
                price = '" . (float)$price . "',
                quantity = '" . (int)$product['quantity_package_sale'] . "',
                manufacturer_id = " . (int)$manufacturer_id . ",
                status = 0,
                stock_status_id = 5,
                date_added = NOW(),
                date_modified = NOW()
        ");
    }

    // 2. product_description для кожної мови
    foreach ($this->languages as $language_id) {
        $qd = $this->query("
            SELECT product_id FROM " . DB_PREFIX . "product_description
            WHERE product_id = " . (int)$product_id . " AND language_id = " . (int)$language_id . " LIMIT 1
        ");

        if (!$qd->num_rows) {
            $this->query("
                INSERT INTO " . DB_PREFIX . "product_description SET
                    product_id = " . (int)$product_id . ",
                    language_id = " . (int)$language_id . ",
                    name = '" . $this->db->escape($product['name']) . "',
                    meta_title = '" . $this->db->escape($product['name']) . "',
                    meta_description = '" . $this->db->escape($product['brief_description']) . "',
                    meta_keyword = '" . $this->db->escape($product['name']) . "'
            ");
        }
    }

    // 3. product_to_category
    $qc = $this->query("
        SELECT product_id FROM " . DB_PREFIX . "product_to_category
        WHERE product_id = " . (int)$product_id . " AND category_id = " . (int)$category_id . " LIMIT 1
    ");

    if (!$qc->num_rows) {
        $this->query("
            INSERT INTO " . DB_PREFIX . "product_to_category SET
                product_id = " . (int)$product_id . ",
                category_id = " . (int)$category_id . "
        ");
    }

    // 4. product_to_store (обовʼязково для OC)
    $qs = $this->query("
        SELECT product_id FROM " . DB_PREFIX . "product_to_store
        WHERE product_id = " . (int)$product_id . " AND store_id = 0 LIMIT 1
    ");

    if (!$qs->num_rows) {
        $this->query("
            INSERT INTO " . DB_PREFIX . "product_to_store SET
                product_id = " . (int)$product_id . ",
                store_id = 0
        ");
    }
}


	/**
	 * Повертає масив product_id, які не мають жодної прив'язаної категорії
	 * @return int[]
	 */
	public function getProductsWithoutCategory(): array
	{
		$query = $this->query("
		    SELECT p.product_id
		    FROM " . DB_PREFIX . "product p
		    LEFT JOIN " . DB_PREFIX . "product_to_category pc 
		        ON pc.product_id = p.product_id
		    LEFT JOIN " . DB_PREFIX . "product_description pd
		        ON pd.product_id = p.product_id
		    WHERE 
		        (
		            pc.category_id IS NULL
		            OR pc.category_id = ''
		            OR pc.category_id = 0
		        )
		      OR (
		            pd.pc_description IS NULL
		            OR TRIM(pd.description) = ''
		          )
		       OR (
		       	pd.name IS NULL
		            OR TRIM(pd.name) = ''
		       ) OR p.image = ''
		");

		if (!$query->rows) {
			return [];
		}

		return array_map('intval', array_column($query->rows, 'product_id'));
	}



	public function syncProductDetails($no_category_ids = [])
	{
		$this->debugLog('Start syncProductDetails');
		

		// 0. Беремо всі product_id без категорій
		

		if (empty($no_category_ids)) {
			$this->debugLog('No additional products syncProductDetails.');
			// НЕ return; — просто працюємо далі
			//$no_category_ids = $this->getProductsWithoutCategory();
		}elseif (is_string($no_category_ids)) {
		    $no_category_ids = [$no_category_ids];
		} elseif (!is_array($no_category_ids)) {
		    // На всяк випадок
		    $no_category_ids = (array)$no_category_ids;
		}
		
	    // 2. Беремо тільки ті, що ще не оновлювались і є в цьому списку
		$products = $this->query("
			SELECT product_id, brain_product_id
			FROM " . DB_PREFIX . "product_to_brain_product
			WHERE ".($no_category_ids?"product_id IN (" . implode(',', $no_category_ids) . ") OR ":"")."
			
			details_added IS NULL OR details_added <= NOW() - INTERVAL 2 DAY ORDER BY details_added ASC
		");


	    if (!$products->rows) {
	        $this->debugLog('No products to update.');
	        return;
	    }

	    $delay = 0.1; // ~3 запити/сек (1/3 ≈ 0.333)
	    
	    foreach ($products->rows as $row) {
	        $brain_product_id = (int)$row['brain_product_id'];
	        $product_id       = (int)$row['product_id'];

	        // Дотримуємося throttle
	        usleep((int)($delay * 1000000));

	        $this->debugLog('[Brain][ProductDetails] Fetching productID=' . $brain_product_id);

			$product_data = $this->getBrainProduct($brain_product_id);

			// Якщо API повернув помилку 31 (Incorrect product)
			if (isset($product_data['error_code']) && (int)$product_data['error_code'] === 31) {

				$this->debugLog('[Brain][ProductDetails][DELETE] Removing brain_product_id=' . $brain_product_id . ' due to API error 31');

				// Видаляємо тільки зв'язок з Brain
				$this->query("
					DELETE FROM " . DB_PREFIX . "product_to_brain_product
					WHERE brain_product_id = " . $brain_product_id . "
				");

				continue; // переходимо до наступного товару
			}

			if (!$product_data) {
				$this->debugLog('[Brain][ProductDetails][ERROR] Failed to fetch productID=' . $brain_product_id);
				continue;
			}

			
			// ---------- КАТЕГОРІЯ ----------
			if (!empty($product_data['categoryID'])) {
				$category_id = (int)$this->getCategoryIdByBrainCategory((int)$product_data['categoryID']);

				if ($category_id > 0) {
					$this->ensureProductCategory($product_id, $category_id);
				} else {
					$this->debugLog('[Brain][ProductDetails][WARN] Category not found for productID=' . $product_id);
				}
			}


	        // ---------- ЦІНА ----------
	        $price = max(
	            (float)$product_data['retail_price_uah'],
	            (float)$product_data['recommendable_price']
	        );
	        if ($price < 75) {
	            $price = ((float)$product_data['price']*43) * 2;
	        }

	        // ---------- ВИРОБНИК ----------
	        $manufacturer_id = $this->getManufacturerIdByBrainVendor((int)$product_data['vendorID']);

	        // ---------- СТАТУС ТОВАРУ ----------
	        $stock_status_id = $this->getStockStatusId($product_data);
	        $in_stock = ($stock_status_id === 7);

	        // ---------- ОНОВЛЕННЯ ТОВАРУ ----------
	        $this->query("
	            UPDATE " . DB_PREFIX . "product SET
	                model = '" . $this->db->escape($product_data['articul']) . "',
	                mpn = '" . $this->db->escape($product_data['product_code']) . "',
	                ean = '" . $this->db->escape($product_data['EAN']) . "',
	                weight = '" . (float)$product_data['weight'] . "',
	                price = '" . (float)$price . "',
	                ".($in_stock?'status = 1,':'')."
	                quantity = '".((int)$stock_status_id==7?'101':'0')."',
	                manufacturer_id = " . (int)$manufacturer_id . ",
	                stock_status_id = " . (int)$stock_status_id . ",
	                date_modified = NOW()
	            WHERE product_id = " . $product_id
	        );

	        foreach ($this->languages as $language_id) {
	            $this->query("
	                UPDATE " . DB_PREFIX . "product_description SET
	                	pc_description = '" . $this->db->escape($product_data['description']) . "',
	                    name = '" . $this->db->escape($product_data['name']) . "',
	                    meta_title = '" . $this->db->escape($product_data['name']) . "',
	                    meta_description = '".$this->db->escape($product_data['brief_description'])."',
	                    meta_keyword = '" . $this->db->escape($product_data['name']) . "'
	                WHERE product_id = " . $product_id . "
	                  AND language_id = " . (int)$language_id
	            );
	        }

	        // ---------- ЗОБРАЖЕННЯ ----------
	        if($in_stock){$image_file = $this->prepareProductImage($product_data, $product_id);}
	        
	        if (isset($image_file)&&$image_file) {
	            $this->query("
	                UPDATE " . DB_PREFIX . "product SET
	                    image = '" . $this->db->escape($image_file) . "'
	                WHERE product_id = " . $product_id
	            );
	        }

	        // ---------- АТРИБУТИ ----------
	        if (!empty($product_data['options']) && is_array($product_data['options'])) {
	            $attr_names = $attr_values = [];
	            foreach ($product_data['options'] as $option) {
	                foreach ($this->languages as $lang_code => $lang_id) {
	                    $attr_names[$lang_id] = $option['name'];
	                    $attr_values[$lang_id] = $option['value'];
	                }
	                $this->setProductAttribute($product_id, $attr_names, $attr_values);
	            }
	        }

	        // ---------- UPDATE pdp_product_to_brain_product ----------
	        $this->query("
	            UPDATE " . DB_PREFIX . "product_to_brain_product SET
	                warranty = '" . $this->db->escape($product_data['warranty']) . "',
	                last_available = NOW(),
	                details_added = NOW()
	            WHERE brain_product_id = " . $brain_product_id
	        );

	        $this->debugLog('[Brain][ProductDetails][OK] Updated productID=' . $product_id);
	    }

	    $this->debugLog('Finish syncProductDetails');
	}

	public function markProductsWithMissingImages()
	{
		$this->debugLog('Start markProductsWithMissingImages');

		// 1. Беремо всі товари
		$products = $this->query("
			SELECT product_id, image
			FROM " . DB_PREFIX . "product
		");

		if (!$products->rows) {
			$this->debugLog('No products found.');
			return;
		}

		$affected = 0;

		foreach ($products->rows as $row) {
			$product_id = (int)$row['product_id'];
			$image      = trim((string)$row['image']);

			$has_image_file = false;

			if ($image !== '') {
				$full_path = DIR_IMAGE . $image;
				if (is_file($full_path)) {
					$has_image_file = true;
				}
			}

			// 2. Якщо картинки немає або файл битий
			if (!$has_image_file) {

				// Скидаємо details_added у NULL
				$this->query("
					UPDATE " . DB_PREFIX . "product_to_brain_product
					SET details_added = NULL
					WHERE product_id = " . $product_id . "
				");

				$affected++;
			}
		}

		$this->debugLog('Finish markProductsWithMissingImages. Affected: ' . $affected);
	}


	protected function getOrCreateCategoryByBrain(int $brain_category_id, string $name): int
	{
		$name = trim($name);

		if ($brain_category_id <= 0 && $name === '') {
			return 0;
		}

		// 1. Шукаємо по brain_category_id
		if ($brain_category_id > 0) {
			$q = $this->db->query("
				SELECT category_id
				FROM pdp_category_to_brain_category
				WHERE brain_category_id = " . (int)$brain_category_id . "
				LIMIT 1
			");

			if (!empty($q->row['category_id'])) {
				return (int)$q->row['category_id'];
			}
		}

		// 2. Шукаємо по імені (case-insensitive)
		if ($name !== '') {
			$q = $this->db->query("
				SELECT cd.category_id
				FROM " . DB_PREFIX . "category_description cd
				WHERE LCASE(cd.name) = '" . $this->db->escape(mb_strtolower($name)) . "'
				LIMIT 1
			");

			if (!empty($q->row['category_id'])) {
				$category_id = (int)$q->row['category_id'];

				// Додаємо зв’язок з brain, якщо його ще нема
				if ($brain_category_id > 0) {
					$this->db->query("
						INSERT IGNORE INTO pdp_category_to_brain_category SET
							category_id = " . (int)$category_id . ",
							brain_category_id = " . (int)$brain_category_id . "
					");
				}

				return $category_id;
			}
		}

		// 3. Створюємо нову категорію
		$this->db->query("
			INSERT INTO " . DB_PREFIX . "category SET
				parent_id = 0,
				`top` = 1,
				`column` = 1,
				sort_order = 0,
				status = 1,
				date_added = NOW(),
				date_modified = NOW()
		");

		$category_id = (int)$this->db->getLastId();

		if (!$category_id) {
			return 0;
		}

		// 4. category_description для всіх мов
		foreach ($this->languages as $language_id) {
			$this->db->query("
				INSERT INTO " . DB_PREFIX . "category_description SET
					category_id = " . (int)$category_id . ",
					language_id = " . (int)$language_id . ",
					name = '" . $this->db->escape($name) . "',
					description = '',
					meta_title = '" . $this->db->escape($name) . "',
					meta_description = '',
					meta_keyword = ''
			");
		}

		// 5. category_to_store (прив’язка до магазину 0)
		$this->db->query("
			INSERT INTO " . DB_PREFIX . "category_to_store SET
				category_id = " . (int)$category_id . ",
				store_id = 0
		");

		// 6. category_path (для кореневої категорії)
		$this->db->query("
			INSERT INTO " . DB_PREFIX . "category_path SET
				category_id = " . (int)$category_id . ",
				path_id = " . (int)$category_id . ",
				level = 0
		");

		// 7. Зв’язок з brain
		if ($brain_category_id > 0) {
			$this->db->query("
				INSERT INTO pdp_category_to_brain_category SET
					category_id = " . (int)$category_id . ",
					brain_category_id = " . (int)$brain_category_id . "
			");
		}

		$this->debugLog('[Category][ADD] Created new category: ' . $name . ' (ID=' . $category_id . ', brain=' . $brain_category_id . ')');

		return $category_id;
	}


	/**
	 * Прив'язує товар до категорії, якщо прив'язки ще нема
	 */
	protected function ensureProductCategory(int $product_id, int $category_id): void
	{
		if ($category_id <= 0) {
			return;
		}

		$check = $this->query("
			SELECT 1
			FROM " . DB_PREFIX . "product_to_category
			WHERE product_id = " . (int)$product_id . "
			  AND category_id = " . (int)$category_id . "
			LIMIT 1
		");

		if ($check->num_rows) {
			return; // вже є прив'язка
		}

		$this->query("
			INSERT INTO " . DB_PREFIX . "product_to_category
			SET product_id = " . (int)$product_id . ",
				category_id = " . (int)$category_id . "
		");
	}


	public function syncProductDetailsEmptyDescription()
	{
	    $this->debugLog('Start syncProductDetailsEmptyDescription');

	    // 1. Знаходимо товари з порожнім описом
	    $products = $this->query("
	        SELECT DISTINCT p.product_id, pbp.brain_product_id
	        FROM " . DB_PREFIX . "product p
	        INNER JOIN " . DB_PREFIX . "product_description pd 
	            ON p.product_id = pd.product_id
	        INNER JOIN " . DB_PREFIX . "product_to_brain_product pbp
	            ON pbp.product_id = p.product_id
	        WHERE (pd.pc_description = '' OR pd.pc_description IS NULL OR LENGTH(pd.pc_description) < 1)
	    ");

	    if (!$products->rows) {
	        $this->debugLog('No products with empty description to update.');
	        return;
	    }

	    $delay = 0.35; // ~3 запити/сек

	    foreach ($products->rows as $row) {
	        $brain_product_id = (int)$row['brain_product_id'];
	        $product_id       = (int)$row['product_id'];

	        usleep((int)($delay * 1000000));

	        $this->debugLog('[Brain][ProductDetails] Fetching productID=' . $brain_product_id);

	        $product_data = $this->getBrainProduct($brain_product_id);
	        if (!$product_data) {
	            $this->debugLog('[Brain][ProductDetails][ERROR] Failed to fetch productID=' . $brain_product_id);
	            continue;
	        }

	        // ---------- ЦІНА ----------
	        $price = max(
	            (float)$product_data['retail_price_uah'],
	            (float)$product_data['recommendable_price']
	        );
	        if ($price < 50) {
	            $price = (float)$product_data['price_uah'] * 2;
	        }

	        // ---------- ВИРОБНИК ----------
	        $manufacturer_id = $this->getManufacturerIdByBrainVendor((int)$product_data['vendorID']);

	        // ---------- СТАТУС ТОВАРУ ----------
	        $stock_status_id = $this->getStockStatusId($product_data);

	        // ---------- ОНОВЛЕННЯ ТОВАРУ ----------
	        $this->query("
	            UPDATE " . DB_PREFIX . "product SET
	                model = '" . $this->db->escape($product_data['articul']) . "',
	                mpn = '" . $this->db->escape($product_data['product_code']) . "',
	                ean = '" . $this->db->escape($product_data['EAN']) . "',
	                weight = '" . (float)$product_data['weight'] . "',
	                price = '" . (float)$price . "',
	                quantity = '100',
	                manufacturer_id = " . (int)$manufacturer_id . ",
	                status = 1,
	                stock_status_id = " . (int)$stock_status_id . ",
	                date_modified = NOW()
	            WHERE product_id = " . (int)$product_id
	        );

	        foreach ($this->languages as $language_id) {
	            $this->query("
	                UPDATE " . DB_PREFIX . "product_description SET
	                    pc_description = '" . $this->db->escape($product_data['description']) . "',
	                    name = '" . $this->db->escape($product_data['name']) . "',
	                    meta_title = '" . $this->db->escape($product_data['name']) . "',
	                    meta_keyword = '" . $this->db->escape($product_data['name']) . "'
	                WHERE product_id = " . (int)$product_id . "
	                  AND language_id = " . (int)$language_id
	            );
	        }

	        // ---------- ЗОБРАЖЕННЯ ----------
	        $image_file = $this->prepareProductImage($product_data, $product_id);
	        if ($image_file) {
	            $this->query("
	                UPDATE " . DB_PREFIX . "product SET
	                    image = '" . $this->db->escape('catalog/products/' . $image_file) . "'
	                WHERE product_id = " . (int)$product_id
	            );
	        }

	        // ---------- АТРИБУТИ ----------
	        if (!empty($product_data['options']) && is_array($product_data['options'])) {
	            $attr_names = $attr_values = [];
	            foreach ($product_data['options'] as $option) {
	                foreach ($this->languages as $lang_code => $lang_id) {
	                    $attr_names[$lang_id]  = $option['name'];
	                    $attr_values[$lang_id] = $option['value'];
	                }
	                $this->setProductAttribute($product_id, $attr_names, $attr_values);
	            }
	        }

	        // ---------- UPDATE product_to_brain_product ----------
	        $this->query("
	            UPDATE " . DB_PREFIX . "product_to_brain_product SET
	                warranty = '" . $this->db->escape($product_data['warranty']) . "',
	                last_available = NOW(),
	                details_added = NOW()
	            WHERE brain_product_id = " . (int)$brain_product_id
	        );

	        $this->debugLog('[Brain][ProductDetails][OK] Updated productID=' . $product_id);
	    }

	    $this->debugLog('Finish syncProductDetailsEmptyDescription');
	}

	private function addProduct(array $data): int
	{
	    $this->query("
	        INSERT INTO " . DB_PREFIX . "product SET
	            model = '" . $this->db->escape($data['model']) . "',
	            mpn = '" . $this->db->escape($data['mpn']) . "',
	            ean = '" . $this->db->escape($data['ean']) . "',
	            weight = '" . (float)$data['weight'] . "',
	            price = '" . (float)$data['price'] . "',
	            quantity = '" . (int)$data['quantity'] . "',
	            manufacturer_id = " . (int)$data['manufacturer_id'] . ",
	            image = '" . $this->db->escape($data['image']) . "',
	            status = 0,
	            stock_status_id = " . (int)$data['stock_status_id'] . ",
	            date_added = NOW(),
	            date_modified = NOW()
	    ");

	    $product_id = (int)$this->db->getLastId();
	    if (!$product_id) {
	        return 0;
	    }

	    foreach ($this->languages as $language_id) {
	        $this->query("
	            INSERT INTO " . DB_PREFIX . "product_description SET
	                product_id = " . $product_id . ",
	                language_id = " . (int)$language_id . ",
	                name = '" . $this->db->escape($data['name']) . "',
	                description = '',
	                meta_title = '" . $this->db->escape($data['name']) . "',
	                meta_description = '" . $this->db->escape($data['meta_description']) . "',
	                meta_keyword = '" . $this->db->escape($data['name']) . "'
	        ");
	    }

	    $this->query("
	        INSERT INTO " . DB_PREFIX . "product_to_category SET
	            product_id = " . $product_id . ",
	            category_id = " . (int)$data['category_id']
	    );

	    $this->query("
	        INSERT INTO " . DB_PREFIX . "product_to_store SET
	            product_id = " . $product_id . ",
	            store_id = " . (int)$this->config->get('config_store_id')
	    );

	    return $product_id;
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

	private function getProducts(int $category_id, int $offset = 0): array
	{
	    $products = [];

	    $params = [
	        'lang'   => $this->safeLanguageCode(),
	        'limit'  => 100,
	        'offset' => $offset,
	        'sortby' => 'productID',
	        'order'  => 'asc'
	    ];

	    // --- перший запит ---
	    $products_data = $this->get('products/' . $category_id, $params);

	    // ❌ реальна помилка API
	    if (
	        !is_array($products_data) ||
	        isset($products_data['status']) && $products_data['status'] === 'error'
	    ) {
	        $this->debugLog("❌ Brain API error для категорії {$category_id}");
	        return [];
	    }

	    $count = (int)($products_data['count'] ?? 0);

	    // ✅ категорія без товарів — це НОРМА
	    if ($count === 0) {
	        $this->debugLog("Категорія {$category_id} не містить товарів");
	        return [];
	    }

	    $list = $products_data['list'] ?? [];

	    if (!is_array($list)) {
	        $this->debugLog("❌ Некоректний формат list для категорії {$category_id}");
	        return [];
	    }

	    $products = $list;
	    $offset  += count($list);

	    $this->debugLog("Отримано {$offset} / {$count} товарів (перший запит)");

	    // --- пагінація ---
	    while ($offset < $count) {
	        sleep(1);

	        $params['offset'] = $offset;
	        $products_data = $this->get('products/' . $category_id, $params);

	        if (
	            !is_array($products_data) ||
	            isset($products_data['status']) && $products_data['status'] === 'error' ||
	            empty($products_data['list'])
	        ) {
	            $this->debugLog("Пагінація завершена для категорії {$category_id}");
	            break;
	        }

	        $batch = $products_data['list'];

	        $products = array_merge($products, $batch);
	        $offset  += count($batch);

	        $this->debugLog("Отримано {$offset} / {$count} товарів");
	    }

	    $this->debugLog("✔ Всі товари отримані для категорії {$category_id} (усього {$count})");

	    return $products;
	}

public function processImageQueueAsync(int $limit = 50, int $workers = 10): void
{
    $this->debugLog('[Brain][ImageQueue] Start ASYNC processing loop');

    while (true) {
        // Безпечний SELECT pending
        $query = $this->safeQuery(" SELECT q.* FROM pdp_image_queue q INNER JOIN " . DB_PREFIX . "product p ON p.product_id = q.product_id WHERE q.status = 'pending' AND p.status = '1' AND p.stock_status_id = '7' ORDER BY q.id ASC LIMIT " . (int)$limit
        );

        if (!$query->num_rows) {
            $this->debugLog('[Brain][ImageQueue] No more pending tasks, exit.');
            break;
        }

        $tasks = $query->rows;

        // Помічаємо як processing
        $ids = array_map(fn($r) => (int)$r['id'], $tasks);
        $this->safeQuery("
            UPDATE pdp_image_queue
            SET status = 'processing', updated_at = NOW()
            WHERE id IN (" . implode(',', $ids) . ")
        ");

        // Ділимо задачі між воркерами
        $chunks = array_chunk($tasks, max(1, ceil(count($tasks) / $workers)));

        foreach ($chunks as $chunk) {
            $pid = pcntl_fork();

            if ($pid == -1) {
                $this->debugLog('[Brain][ImageQueue][ERROR] Cannot fork process');
                continue;
            }

            if ($pid === 0) {
                // Child process — створюємо нове DB-з'єднання
                $childDb = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);

                foreach ($chunk as $task) {
                    $taskId = (int)$task['id'];

                    try {
                        $this->debugLog('[Brain][ImageQueue] Child processing task #' . $taskId);

                        $result = $this->saveImage(
                            DIR_IMAGE . $task['target_dir'],
                            $task['target_name'],
                            $task['source_url'],
                            0,
                            -1
                        );

                        if (!$result) {
                            throw new \Exception('saveImage returned false');
                        }

                        $childDb->query("
                            UPDATE pdp_image_queue
                            SET status = 'done', updated_at = NOW(), error = NULL
                            WHERE id = " . $taskId
                        );

                        $this->debugLog('[Brain][ImageQueue][OK] Task #' . $taskId . ' saved as ' . $result);

                    } catch (\Throwable $e) {
                        $childDb->query("
                            UPDATE pdp_image_queue
                            SET status = 'error', updated_at = NOW(), error = '" . $childDb->escape($e->getMessage()) . "'
                            WHERE id = " . $taskId
                        );

                        $this->debugLog('[Brain][ImageQueue][ERROR] Task #' . $taskId . ': ' . $e->getMessage());
                    }
                }

                exit(0); // завершення child
            }
        }

        // Чекаємо завершення всіх дітей
        while (pcntl_wait($status) > 0) {}

        $this->debugLog('[Brain][ImageQueue] Batch finished, fetching next...');
    }

    $this->debugLog('[Brain][ImageQueue] ASYNC processing fully finished');
}

// Безпечна обгортка для SELECT/UPDATE
private function safeQuery(string $sql)
{
    try {
        return $this->db->query($sql);
    } catch (\Exception $e) {
        if (strpos($e->getMessage(), 'Server has gone away') !== false) {
            $this->debugLog('[Brain][ImageQueue] DB reconnect due to gone away');
            $this->db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
            return $this->db->query($sql);
        }
        throw $e;
    }
}


	/**
	 * Отримати повні дані товару з Brain API
	 *
	 * @param int $productID - ID товару у Brain
	 * @param string $lang - мова результату: ua, ru або ua_ru
	 * @return array|false - масив даних про товар або false при помилці
	 */
public function getBrainProduct(int $productID, string $lang = 'ua')
{
    if (!$productID) {
        $this->debugLog('[BrainAPI] getBrainProduct: Invalid productID');
        return false;
    }

    if (!$this->auth()) {
        $this->debugLog('[BrainAPI] getBrainProduct: Authorization failed');
        return false;
    }

    $params = [];
    if ($lang) {
        $params['lang'] = $lang;
    }

    $result = $this->get("product/{$productID}", $params);

    // Повторна авторизація якщо SID expired
    if (isset($result['error_code']) && in_array($result['error_code'], ['4', '5'])) {
        $this->debugLog('[BrainAPI] getBrainProduct: SID expired, re-auth...');
        $this->sid = null;

        if (!$this->auth()) {
            return false;
        }

        $result = $this->get("product/{$productID}", $params);
    }

    if (!$result || !is_array($result)) {
        return false;
    }

    // 🔴 КЛЮЧОВЕ ВИПРАВЛЕННЯ
	if (isset($result['error_code']) && (int)$result['error_code'] !== 0) {

		$error_code = (int)$result['error_code'];

		$this->debugLog(
			'[BrainAPI] getBrainProduct: API error ' .
			$error_code .
			' for productID=' . $productID
		);

		// 🔴 Якщо товар не існує — повертаємо спец-маркер
		if ($error_code === 31) {
			return ['error_code' => 31];
		}

		// Інші помилки — як і раніше
		return false;
	}


    // Додатковий захист — перевірка обов’язкових полів
    if (empty($result['productID']) || empty($result['name'])) {
        $this->debugLog(
            '[BrainAPI] getBrainProduct: Incomplete data for productID=' . $productID
        );
        return false;
    }

    return $result;
}

public function removeProductsByCondition(string $condition): int
{
    $this->debugLog('[Cleanup] Start removeProductsByCondition: ' . $condition);

    // --------------------------
    // 1. Парсинг аргументу
    // --------------------------
    if (!preg_match('/^([a-z_]+)-([a-z_]+)=(.*)$/i', $condition, $m)) {
        $this->debugLog('[Cleanup][ERROR] Invalid condition format');
        return 0;
    }

    $table  = $m[1];
    $column = $m[2];
    $value  = trim($m[3]);

    // прибираємо лапки якщо передані ""
    if ($value === '""' || $value === "''") {
        $value = '';
    }

    // --------------------------
    // 2. whitelist дозволених таблиць
    // --------------------------
    $allowedTables = [
        'product',
        'product_description',
        'product_attribute',
        'product_to_category',
        'product_to_store',
        'product_image',
        'product_to_brain_product',
        'image_queue'
    ];

    if (!in_array($table, $allowedTables)) {
        $this->debugLog('[Cleanup][ERROR] Table not allowed: ' . $table);
        return 0;
    }

    // --------------------------
    // 3. Формуємо WHERE
    // --------------------------
    $where = '';

    if ($value === '') {
        $where = "($column IS NULL OR TRIM($column) = '')";
    } elseif (is_numeric($value)) {
        $where = "$column = " . (int)$value;
    } else {
        $where = "$column = '" . $this->db->escape($value) . "'";
    }

    // --------------------------
    // 4. Отримуємо product_id
    // --------------------------
    $query = $this->query("
        SELECT DISTINCT product_id
        FROM " . DB_PREFIX . $table . "
        WHERE $where
    ");

    if (!$query->rows) {
        $this->debugLog('[Cleanup] No products found');
        return 0;
    }

    $deleted = 0;

    foreach ($query->rows as $row) {

        $product_id = (int)$row['product_id'];

        // --- Отримуємо головне зображення
        $imgQuery = $this->query("
            SELECT image
            FROM " . DB_PREFIX . "product
            WHERE product_id = " . $product_id
        );

        if (!empty($imgQuery->row['image'])) {
            $imagePath = DIR_IMAGE . $imgQuery->row['image'];
            if (is_file($imagePath)) {
                @unlink($imagePath);
                $this->debugLog('[Cleanup] Image deleted: ' . $imagePath);
            }
        }

        $this->db->query("START TRANSACTION");

        try {

            $this->query("DELETE FROM " . DB_PREFIX . "product_to_brain_product WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product_attribute WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product_description WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product_image WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product_to_store WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "image_queue WHERE product_id = " . $product_id);
            $this->query("DELETE FROM " . DB_PREFIX . "product WHERE product_id = " . $product_id);

            $this->db->query("COMMIT");

            $deleted++;
            $this->debugLog('[Cleanup] Deleted product_id=' . $product_id);

        } catch (\Throwable $e) {

            $this->db->query("ROLLBACK");
            $this->debugLog('[Cleanup][ERROR] Failed product_id=' . $product_id . ' : ' . $e->getMessage());
        }
    }

    $this->debugLog('[Cleanup] Finished. Total deleted: ' . $deleted);

    return $deleted;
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
	public function saveImage($dir, $filename, $url, $is_subdir = 0, $id = -1)
	{
	    $dir = rtrim($dir, '/') . '/';

	    if (!is_dir($dir)) {
	        if (!@mkdir($dir, 0755, true)) {
	            $this->debugLog("[Image][ERROR] Не удалось создать каталог: {$dir}");
	            return false;
	        }
	    }

	    // ---------- ІМʼЯ ФАЙЛУ ----------
	    $file = $filename;
	    if ($id >= 0) {
	        $file .= '-' . $id;
	    }
	    $file .= '.webp';

	    $full_path = $dir . $file;

	    if (is_file($full_path) && $this->skip_update_isset_product_image == 1) {
	        $this->debugLog("[Image][SKIP] Уже существует: {$file}");
	        return $file;
	    }

	    // ---------- ЗАВАНТАЖЕННЯ ----------
	    $this->debugLog("[Image] Download: {$url}");
	    $raw = $this->getUrl($url);

	    if (!$raw) {
	        $this->debugLog("[Image][ERROR] Не удалось загрузить изображение");
	        return false;
	    }

	    $img = @imagecreatefromstring($raw);
	    if (!$img) {
	        $this->debugLog("[Image][ERROR] imagecreatefromstring failed");
	        return false;
	    }

	    if (!function_exists('imagewebp')) {
	        $this->debugLog("[Image][ERROR] GD не поддерживает WEBP");
	        imagedestroy($img);
	        return false;
	    }

	    // ---------- WEBP ----------
	    imagepalettetotruecolor($img);
	    imagealphablending($img, true);
	    imagesavealpha($img, true);

	    $quality = 85; // оптимально для товарів

	    if (!imagewebp($img, $full_path, $quality)) {
	        $this->debugLog("[Image][ERROR] Не удалось сохранить WEBP: {$file}");
	        imagedestroy($img);
	        return false;
	    }

	    imagedestroy($img);

	    $this->debugLog("[Image][OK] Saved WEBP: {$file}");

	    return $file;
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
    
	public function rebuildAllCategoryPaths() {

	    // 1. Очистити таблицю path повністю
	    $this->db->query("TRUNCATE `" . DB_PREFIX . "category_path`");

	    // 2. Знайти всі кореневі категорії
	    // (ті, у кого parent_id = 0 або parent_id не існує)
	    $query = $this->db->query("
	        SELECT c.category_id 
	        FROM " . DB_PREFIX . "category c
	        LEFT JOIN " . DB_PREFIX . "category p 
	            ON (c.parent_id = p.category_id)
	        WHERE c.parent_id = 0 
	           OR p.category_id IS NULL
	    ");

	    foreach ($query->rows as $row) {
	        $this->repairCategoryBranch($row['category_id'], 0);
	    }
	}

	private function repairCategoryBranch($category_id, $level = 0) {

	    // Якщо є батько — беремо його шлях
	    $query = $this->db->query("
	        SELECT parent_id 
	        FROM " . DB_PREFIX . "category 
	        WHERE category_id = '" . (int)$category_id . "'
	    ");

	    $parent_id = (int)$query->row['parent_id'];

	    if ($parent_id > 0) {

	        $parent_paths = $this->db->query("
	            SELECT * 
	            FROM " . DB_PREFIX . "category_path 
	            WHERE category_id = '" . (int)$parent_id . "' 
	            ORDER BY level ASC
	        ");

	        foreach ($parent_paths->rows as $path) {
	            $this->db->query("
	                INSERT INTO " . DB_PREFIX . "category_path 
	                SET category_id = '" . (int)$category_id . "',
	                    path_id = '" . (int)$path['path_id'] . "',
	                    level = '" . (int)$path['level'] . "'
	            ");
	        }

	        $level = count($parent_paths->rows);
	    }

	    // Додаємо саму себе
	    $this->db->query("
	        INSERT INTO " . DB_PREFIX . "category_path 
	        SET category_id = '" . (int)$category_id . "',
	            path_id = '" . (int)$category_id . "',
	            level = '" . (int)$level . "'
	    ");

	    // Знайти дітей
	    $children = $this->db->query("
	        SELECT category_id 
	        FROM " . DB_PREFIX . "category 
	        WHERE parent_id = '" . (int)$category_id . "'
	    ");

	    foreach ($children->rows as $child) {
	        $this->repairCategoryBranch($child['category_id'], $level + 1);
	    }
	}

    

}

?>
