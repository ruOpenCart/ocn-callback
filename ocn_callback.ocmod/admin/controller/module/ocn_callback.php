<?php
namespace Opencart\Admin\Controller\Extension\OcnCallback\Module;

class OcnCallback extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_callback/module/ocn_callback';
	private const KIT = 'extension/ocn_callback/kit/';
	private const GROUP = 'module_ocn_callback';
	private const HISTORY = ['type' => 'setting', 'group' => self::GROUP];
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) return;

		$this->load->model(self::KIT . 'setup');
		$this->model_extension_ocn_callback_kit_setup->install();
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_callback` (
			`callback_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`store_id` INT UNSIGNED NOT NULL,
			`telephone` VARCHAR(24) NOT NULL,
			`information_id` INT UNSIGNED NOT NULL,
			`language_id` INT UNSIGNED NOT NULL,
			`consent_hash` CHAR(64) NOT NULL,
			`request_key` CHAR(64) NOT NULL,
			`created` DATETIME NOT NULL,
			`handled` TINYINT NOT NULL DEFAULT 0,
			PRIMARY KEY (`callback_id`), UNIQUE KEY (`request_key`), KEY (`store_id`, `handled`, `callback_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	}

	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) return;
		$this->load->model(self::KIT . 'setup');
		$this->model_extension_ocn_callback_kit_setup->uninstall();
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language(self::KIT . 'settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $token);
		$data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		if ($data['can_modify']) {
			$this->load->model(self::KIT . 'setup');
			$this->model_extension_ocn_callback_kit_setup->ensure();
		}

		$this->load->model('catalog/information');
		$data['articles'] = $this->model_catalog_information->getInformations();
		$data['information_id'] = (int)$this->config->get(self::GROUP . '_information_id');
		if ($data['can_modify']) {
			$page = max(1, min(100000, (int)($this->request->get['page'] ?? 1)));
			$offset = ($page - 1) * 25;
			$rows = $this->db->query("SELECT `callback_id`, `telephone`, `created`, `handled` FROM `" . DB_PREFIX . "ocn_callback` WHERE `store_id` = 0 ORDER BY `handled`, `callback_id` DESC LIMIT " . $offset . ",26")->rows;
			$data['requests'] = array_slice($rows, 0, 25);
			$data['next'] = count($rows) > 25 ? $this->url->link(self::ROUTE, $token . '&page=' . ($page + 1)) : '';
			$data['previous'] = $page > 1 ? $this->url->link(self::ROUTE, $token . '&page=' . ($page - 1)) : '';
			$data['handle'] = $this->url->link(self::ROUTE . '.handle', $token);
		}
		$data['status'] = (int)$this->config->get(self::GROUP . '_status');
		$this->load->model(self::KIT . 'version');
		$data['version_panel'] = $this->model_extension_ocn_callback_kit_version->panel(self::ROUTE);
		$data['history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $token);
		$this->document->addStyle('../extension/ocn_callback/admin/view/stylesheet/kit/settings-history.css');
		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_callback/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		foreach (['header', 'column_left', 'footer'] as $part) $data[$part] = $this->load->controller('common/' . $part);
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function release(): void {
		$this->load->model(self::KIT . 'version');
		$this->model_extension_ocn_callback_kit_version->endpoint(self::ROUTE);
	}

	public function settingsHistory(): void {
		$this->load->language(self::ROUTE);
		$this->load->model(self::KIT . 'settings_history');
		$this->model_extension_ocn_callback_kit_settings_history->handle('callback', self::HISTORY + [
			'validate' => function (array $data): array {
				return !$data || $this->settings($data) == $data ? [] : [$this->language->get('error_rule')];
			}
		]);
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$settings = $this->settings($this->request->post)) {
			$json['error'] = $this->language->get('error_rule');
		} else {
			$this->load->model('setting/setting');
			$this->load->model(self::KIT . 'settings_history');
			$history = $this->model_extension_ocn_callback_kit_settings_history;
			$before = $history->read('callback', 0, self::HISTORY);
			$this->model_setting_setting->editSetting(self::GROUP, $settings);
			$history->record('callback', 0, $before, self::HISTORY);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->setOutput(json_encode($json));
	}

	private function settings(array $input): array {
		$prefix = self::GROUP . '_';
		$status = $input[$prefix . 'status'] ?? '0';
		if (!in_array($status, [0, 1, '0', '1'], true)) return [];
		$id = filter_var($input[$prefix . 'information_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
		if ($id === false) return [];
		if ($status) {
			$this->load->model('catalog/information');
			$article = $this->model_catalog_information->getInformation($id);
			if (!$id || empty($article['status'])) return [];
		}
		return [$prefix . 'status' => (int)$status, $prefix . 'information_id' => $id];
	}

	public function handle(): void {
		if ($this->request->server['REQUEST_METHOD'] === 'POST' && $this->user->hasPermission('modify', self::ROUTE)) {
			$id = (int)($this->request->post['callback_id'] ?? 0);
			$this->db->query("UPDATE `" . DB_PREFIX . "ocn_callback` SET `handled` = 1 WHERE `store_id` = 0 AND `callback_id` = " . $id);
		}
		$this->response->redirect($this->url->link(self::ROUTE, 'user_token=' . $this->session->data['user_token'], true));
	}
}
