<?php
namespace Opencart\System\Engine;
class Controller {
	public $config, $language, $model_catalog_information, $load, $request, $session, $db, $response;
}
const DB_PREFIX = 'demo_';
define('DB_PREFIX', DB_PREFIX);
require __DIR__ . '/../ocn_callback.ocmod/catalog/controller/module/ocn_callback.php';
$module = new \Opencart\Catalog\Controller\Extension\OcnCallback\Module\OcnCallback();
$method = new \ReflectionMethod($module, 'telephone');
foreach (['+1 (555) 123-4567' => '+15551234567', '555' => '', '999999999999999999' => '', 'foo' => ''] as $raw => $expected) {
	if ($method->invoke($module, (string)$raw) !== $expected) throw new \RuntimeException('telephone');
}
$stub = new class {
	public int $saved = 0;
	public array $output = [];
	public function get($key) {return $key === 'module_ocn_callback_status' ? true : (in_array($key, ['config_store_id','config_language_id']) ? 0 : $key);}
	public function model($route) {}
	public function language(...$args) {}
	public function getInformation($id) {return ['information_id' => 1, 'title' => 'test', 'description' => 'test'];}
	public function addHeader($key) {}
	public function setOutput($json) {$this->output = json_decode($json, true);}
	public function escape($raw) {return $raw;}
	public function query($sql) {$this->saved++;}
};
$module->config = $module->load = $module->db = $module->response = $module->language = $module->model_catalog_information = $stub;
$module->session = (object)['data' => ['ocn_callback_token' => 'demo']];
$module->request = (object)['server' => ['REQUEST_METHOD' => 'POST'], 'post' => []];
$module->send();
if (!isset($stub->output['error'])) throw new \RuntimeException('nonce');
$module->request->post = ['token'=>'demo', 'digest' => hash('sha256', '1:0:test:test')];
$module->send();
if (count($stub->output['fields'] ?? []) !== 2 || $stub->saved) throw new \RuntimeException('fields');
$module->request->post += ['telephone' => '+15551234567', 'agree' => '1'];
$module->send();
if (!isset($stub->output['success']) || $stub->saved !== 1) throw new \RuntimeException('insert');
$module->send();
if (!isset($stub->output['error']) || $stub->saved !== 1) throw new \RuntimeException('replay');
echo "Phone, consent, session and duplicate checks OK\n";
