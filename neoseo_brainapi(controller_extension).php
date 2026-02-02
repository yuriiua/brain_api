<?php

require_once( DIR_SYSTEM . '/engine/neoseo_controller.php');
require_once( DIR_SYSTEM . '/engine/neoseo_view.php' );

class ControllerExtensionModuleNeoseoBrainApi extends NeoseoController {
	private $error = array();

	public function __construct($registry) {
		parent::__construct($registry);
		$this->_moduleSysName = "neoseo_brainapi";
		$this->_module_code="neoseo_brainapi";
		$this->_modulePostfix = ""; // Постфикс для разных типов модуля, поэтому переходим на испольлзование "neoseo_brainapi"
		$this->_logFile = "neoseo_brainapi.log";

		$this->debug = $this->config->get("neoseo_brainapi_debug") == 1;
	}

public function index() {

    $this->log->write('[BrainAPI][index] START');

    //$this->checkLicense();
    //$this->upgrade();

    $this->load->model('tool/neoseo_brainapi');
    
    $this->log->write('[BrainAPI][index] model_tool_neoseo_brainapi object=' . 
	    (is_object($this->model_tool_neoseo_brainapi) ? 'OK' : 'NOT OBJECT')
	);

    $this->document->addStyle('view/javascript/bootstrap3-editable/css/bootstrap-editable.css');
    $this->document->addScript('view/javascript/bootstrap3-editable/js/bootstrap-editable.js');

    $data = $this->load->language('extension/' . $this->_route . '/neoseo_brainapi');
    $this->log->write('[BrainAPI][index] Language loaded');

    $this->document->setTitle($this->language->get('heading_title_raw'));

    $this->load->model('setting/setting');

    /* ===== POST processing ===== */
    if ($this->request->server['REQUEST_METHOD'] === 'POST') {
        $this->log->write('[BrainAPI][index] POST detected');

        if ($this->validate()) {
            $this->log->write('[BrainAPI][index] Validation passed');

            $post_data = $this->request->post;

            if (isset($post_data['neoseo_brainapi_categories'])) {
                $this->log->write('[BrainAPI][index] Updating category links');
                $this->model_tool_neoseo_brainapi->updateCategoryLinks(
                    $post_data['neoseo_brainapi_categories']
                );
                unset($post_data['neoseo_brainapi_categories']);
            }

            $this->model_setting_setting->editSetting('neoseo_brainapi', $post_data);
            $this->log->write('[BrainAPI][index] Settings saved');

            if (!empty($this->request->post['remove_categories'])) {
                $this->log->write('[BrainAPI][index] Removing categories: ' .
                    implode(',', $this->request->post['remove_categories'])
                );
                $this->model_tool_neoseo_brainapi->deleteCategories(
                    $this->request->post['remove_categories']
                );
            }

            $this->model_extension_module_neoseo_brainapi
                ->setModuleStatus($this->request->post['neoseo_brainapi_status']);

            $this->session->data['success'] = $this->language->get('text_success');

            $this->log->write('[BrainAPI][index] Redirect after save, action=' . $this->request->post['action']);

            if ($this->request->post['action'] === 'save') {
                $this->response->redirect(
                    $this->url->link(
                        'extension/' . $this->_route . '/neoseo_brainapi',
                        'user_token=' . $this->session->data['user_token'],
                        true
                    )
                );
            } else {
                $this->response->redirect(
                    $this->url->link(
                        'marketplace/extension',
                        'user_token=' . $this->session->data['user_token'],
                        true
                    )
                );
            }
        } else {
            $this->log->write('[BrainAPI][index] Validation FAILED');
        }
    }

    /* ===== Data building ===== */
    $this->log->write('[BrainAPI][index] Preparing data');

    $data["neoseo_brainapi_categories"] = $this->model_tool_neoseo_brainapi->getCategories("ua");
    $this->log->write('[BrainAPI][index] Brain categories loaded: ' . count($data["neoseo_brainapi_categories"]));

    $data["neoseo_brainapi_stocks"] = $this->model_tool_neoseo_brainapi->getStocks();

    $this->load->model('catalog/category');
    $categories = $this->model_catalog_category->getCategories([
        'sort'  => 'name',
        'order' => 'ASC'
    ]);
    $this->log->write('[BrainAPI][index] OC categories loaded: ' . count($categories));

    /* ===== Final render ===== */
    $data["logs"] = $this->getLogs();
    $data["user_token"] = $this->session->data['user_token'];

    $data['header'] = $this->load->controller('common/header');
    $data['column_left'] = $this->load->controller('common/column_left');
    $data['footer'] = $this->load->controller('common/footer');

    $this->log->write('[BrainAPI][index] Rendering view');

    $this->response->setOutput(
        $this->load->view(
            'extension/' . $this->_route . '/neoseo_brainapi',
            $data
        )
    );

    $this->log->write('[BrainAPI][index] END');
}



	public function unbind_category($category_id) {
		$this->load->model('module/' . "neoseo_brainapi");
		$this->{'model_module_' . "neoseo_brainapi"}->unbindCategory($category_id);
	}

	public function unbind_product($product_id) {
		$this->load->model('module/' . "neoseo_brainapi");
		$this->{'model_module_' . "neoseo_brainapi"}->unbindProduct($product_id);
	}

	public function unbind_manufacturer($manufacturer_id) {
		$this->load->model('module/' . "neoseo_brainapi");
		$this->{'model_module_' . "neoseo_brainapi"}->unbindManufacturer($manufacturer_id);
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/' . $this->_route . '/' . "neoseo_brainapi")) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function sortByName($a, $b){
		return strcmp($a['name'],$b['name']);
	}

	private function getAllCategories($categories, $parent_id = 0, $parent_name = '') {
		$output = array();

		if (array_key_exists($parent_id, $categories)) {
			if ($parent_name != '') {
				$parent_name .= ' &gt; ';
			}

			foreach ($categories[$parent_id] as $category) {
				$output[$category['category_id']] = array(
					'category_id' => $category['category_id'],
					'name'		=> $parent_name . $category['name']
				);

				$output += $this->getAllCategories($categories, $category['category_id'], $parent_name . $category['name']);
			}
		}

		uasort($output, array($this, 'sortByName'));

		return $output;
	}

}
