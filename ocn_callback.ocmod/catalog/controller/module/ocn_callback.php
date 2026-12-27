<?php
namespace Opencart\Catalog\Controller\Extension\OcnCallback\Module;

class OcnCallback extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_callback/module/ocn_callback';

	private function article(): array {
		if (!$this->config->get('module_ocn_callback_status') || (int)$this->config->get('config_store_id') !== 0) return [];
		$this->load->model('catalog/information');
		$article = $this->model_catalog_information->getInformation((int)$this->config->get('module_ocn_callback_information_id'));
		if (empty($article['description']) || empty($article['information_id'])) return [];
		$article['digest'] = hash('sha256', $article['information_id'] . ':' . $this->config->get('config_language_id') . ':' . $article['title'] . ':' . $article['description']);
		return $article;
	}

	public function index(): string {
		if ($this->config->get('ocn_callback_rendered')) return '';
		$article = $this->article();
		if (!$article) return '';
		$this->config->set('ocn_callback_rendered', true);
		$this->load->language(self::ROUTE, 'ocn_callback');
		$this->document->addStyle('extension/ocn_callback/catalog/view/stylesheet/callback.css');
		$this->document->addScript('extension/ocn_callback/catalog/view/javascript/callback.js', 'footer');
		$language = $this->config->get('config_language');
		$this->session->data['ocn_callback_token'] ??= bin2hex(random_bytes(24));
		$data = [
			'token' => $this->session->data['ocn_callback_token'],
			'digest' => $article['digest'],
			'send' => $this->url->link(self::ROUTE . '.send', ['language' => $language]),
			'terms' => $this->url->link('information/information', ['language' => $language, 'information_id' => (int)$article['information_id']])
		];
		return $this->load->view(self::ROUTE, $data);
	}

	private function telephone(mixed $raw): string {
		if (!is_string($raw) || strlen($raw) > 32) return '';
		$value = preg_replace('/[ ()-]/', '', $raw);
		return preg_match('/^\+?[0-9]{7,15}$/D', $value) ? $value : '';
	}

	public function send(): void {
		$this->load->language(self::ROUTE, 'ocn_callback');
		$article = $this->article();
		$post = $this->request->post;
		$token = $this->session->data['ocn_callback_token'] ?? '';
		$json = [];
		if (!$article || $this->request->server['REQUEST_METHOD'] !== 'POST' || !$token
			|| !is_string($post['token'] ?? null) || !hash_equals($token, $post['token'])
			|| ($post['digest'] ?? '') !== $article['digest'] || ($post['website'] ?? '') !== '') {
			$json['error'] = $this->language->get('ocn_callback_error_callback');
		} elseif (time() - (int)($this->session->data['ocn_callback_time'] ?? 0) < 60) {
			$json['error'] = $this->language->get('ocn_callback_error_callback_limit');
		} else {
			$phone = $this->telephone($post['telephone'] ?? null);
			if (!$phone) $json['fields']['telephone'] = $this->language->get('ocn_callback_error_callback_phone');
			if (($post['agree'] ?? '') !== '1') $json['fields']['agree'] = $this->language->get('ocn_callback_error_callback_agree');
			if (!$json) {
				// Parallel submissions of this form share a unique key. No token is stored.
				$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_callback` SET `store_id` = 0, `telephone` = '" . $this->db->escape($phone)
					. "', `information_id` = " . (int)$article['information_id'] . ", `language_id` = " . (int)$this->config->get('config_language_id')
					. ", `consent_hash` = '" . $article['digest'] . "', `request_key` = '" . hash('sha256', $token)
					. "', `created` = NOW() ON DUPLICATE KEY UPDATE `callback_id` = `callback_id`");
				$this->session->data['ocn_callback_time'] = time();
				unset($this->session->data['ocn_callback_token']);
				$json['success'] = $this->language->get('ocn_callback_text_callback_success');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}
}
