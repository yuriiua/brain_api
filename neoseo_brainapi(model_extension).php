<?php


require_once DIR_SYSTEM . "/engine/neoseo_model.php";
class ModelExtensionModuleNeoseoBrainApi extends NeoseoModel
{
    public function __construct($registry)
    {
        parent::__construct($registry);
        $this->_moduleSysName = "neoseo_brainapi";
        $this->_module_code = "neoseo_brainapi";
        $this->_modulePostfix = "";
        $this->_logFile = $this->_moduleSysName() . ".log";
        $this->debug = $this->config->get($this->_moduleSysName() . "_debug") == 1;
        $this->addAccessLevels();
        $this->params = ["status" => 1, "module_key" => "", "debug" => 0, "username" => "", "password" => "", "root_categories" => [], "categories" => [], "categories_load" => [], "category_main_menu" => 0, "brainapi_stocks" => [], "product_code" => "upc", "category_neoseo_menu" => 0, "stocks_expected" => 0, "autocreate_category" => 1, "product_initial_status" => 1, "product_initial_stock_status" => 5, "product_initial_subtract" => 0, "product_add_parent_categories" => 0, "product_update_description" => 1, "product_update_image" => 1, "product_update_attribute" => 1, "product_update_filter" => 1, "product_update_manufacturer" => 1, "connect_timeout" => 5, "lookup_product_image_code" => "sku", "add_product_images" => 0, "update_product_images" => 0, "separate_product_image_folders" => 0, "skip_update_isset_product_image" => 1, "name_product_image" => "name", "subdir_product_image" => "product"];
        $this->options_levels = ["module_key" => 0, "status" => 0, "debug" => 0, "username" => 1, "password" => 1, "root_categories" => 1, "categories" => 1, "categories_load" => 1, "category_main_menu" => 1, "brainapi_stocks" => 1, "product_code" => 1, "category_neoseo_menu" => 1, "stocks_expected" => 1, "autocreate_category" => 1, "product_initial_status" => 1, "product_initial_stock_status" => 1, "product_initial_subtract" => 1, "product_add_parent_categories" => 1, "product_update_description" => 1, "product_update_image" => 1, "product_update_attribute" => 1, "product_update_filter" => 1, "product_update_manufacturer" => 1, "connect_timeout" => 1, "lookup_product_image_code" => 1, "add_product_images" => 1, "update_product_images" => 1, "separate_product_image_folders" => 1, "skip_update_isset_product_image" => 1, "name_product_image" => 1, "subdir_product_image" => 1];
    }
    public function install()
    {
        if (!$this->isAccesible("install", true)) {
            return "";
        }
        $this->initParams($this->params);
        $this->_obfuscated_FF8EA18B9787BD9BA39983888D86B1ACA3B4B78F8284B1_();
        $this->load->model("user/user_group");
        $this->model_user_user_group->addPermission($this->user->getId(), "access", "module/" . $this->_moduleSysName());
        $this->model_user_user_group->addPermission($this->user->getId(), "modify", "module/" . $this->_moduleSysName());
        $this->model_user_user_group->addPermission($this->user->getId(), "access", "tool/" . $this->_moduleSysName());
        $this->model_user_user_group->addPermission($this->user->getId(), "modify", "tool/" . $this->_moduleSysName());
        $this->load->model("setting/event");
        $this->model_setting_event->addEvent($this->_moduleSysName(), "post.admin.category.delete", "module/neoseo_brainapi/unbind_category");
        $this->model_setting_event->addEvent($this->_moduleSysName(), "post.admin.product.delete", "module/neoseo_brainapi/unbind_product");
        $this->model_setting_event->addEvent($this->_moduleSysName(), "post.admin.manufacturer.delete", "module/neoseo_brainapi/unbind_manufacturer");
        return true;
    }
    public function uninstall()
    {
        if (!$this->isAccesible("uninstall", true)) {
            return "";
        }
        $this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = '" . $this->_moduleSysName() . "'");
        $this->db->query("DROP TABLE " . DB_PREFIX . "category_to_brain_category");
        $this->db->query("DROP TABLE " . DB_PREFIX . "product_to_brain_product");
        $this->db->query("DROP TABLE " . DB_PREFIX . "ocfilter_to_brain_filter");
        $this->db->query("DROP TABLE " . DB_PREFIX . "manufacturer_to_brain_vendor");
        $this->load->model("setting/event");
        $this->model_setting_event->_obfuscated_FFB38A96A1B883AF8EA39797A391B0B79584A4B095A4B1_($this->_moduleSysName());
        return true;
    }
    public function upgrade()
    {
        if (!$this->isAccesible("upgrade", true)) {
            return "";
        }
        $this->initParams($this->params);
        $this->_obfuscated_FF8EA18B9787BD9BA39983888D86B1ACA3B4B78F8284B1_();
        return true;
    }
    public function unbindCategory($category_id)
    {
        if (!$this->isAccesible("unbindCategory", true)) {
            return "";
        }
        $sql = "DELETE FROM " . DB_PREFIX . "category_to_brain_category WHERE category_id = '" . (int) $category_id . "'";
        $this->db->query($sql);
    }
    public function unbindProduct($product_id)
    {
        if (!$this->isAccesible("unbindProduct", true)) {
            return "";
        }
        $sql = "DELETE FROM " . DB_PREFIX . "product_to_brain_product WHERE product_id = '" . (int) $product_id . "'";
        $this->db->query($sql);
    }
    public function unbindFilter($filter_id)
    {
        if (!$this->isAccesible("unbindFilter", true)) {
            return "";
        }
        $sql = "DELETE FROM " . DB_PREFIX . "filter_to_brain_filter WHERE filter_id = '" . (int) $filter_id . "'";
        $this->db->query($sql);
    }
    public function unbindManufacturer($manufacturer_id)
    {
        if (!$this->isAccesible("unbindManufacturer", true)) {
            return "";
        }
        $sql = "DELETE FROM " . DB_PREFIX . "manufacturer_to_brain_vendor WHERE manufacturer_id = '" . (int) $manufacturer_id . "'";
        $this->db->query($sql);
    }
    public function _obfuscated_FF8EA18B9787BD9BA39983888D86B1ACA3B4B78F8284B1_()
    {
        if (!$this->isAccesible("installTables", true)) {
            return "";
        }
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "category_to_brain_category` (`category_id` int(11) NOT NULL,`brain_category_id` int(11) NOT NULL,PRIMARY KEY (`category_id`,`brain_category_id`)) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;");
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "product_to_brain_product` (`product_id` int(11) NOT NULL,`brain_product_id` int(11) NOT NULL,`warranty` int(4) NOT NULL,`last_available` date NOT NULL,PRIMARY KEY (`product_id`,`brain_product_id`)) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;");
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocfilter_to_brain_filter` (`filter_id` int(11) NOT NULL,`brain_filter_id` varchar(255) NOT NULL,PRIMARY KEY (`filter_id`,`brain_filter_id`)) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;");
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "manufacturer_to_brain_vendor` (`manufacturer_id` int(11) NOT NULL,`brain_vendor_id` int(11) NOT NULL,PRIMARY KEY (`manufacturer_id`,`brain_vendor_id`)) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;");
    }
    private function addAccessLevels()
    {
        $this->setAccessLevels(["unbindProduct" => 2, "install" => 0, "installTables" => 0, "upgrade" => 0, "uninstall" => 0, "unbindFiltert" => 2, "unbindManufacturer" => 2]);
    }
}

?>