<?php
namespace gateways\hpj_wechat_pay\lib;

class XunhupayClient
{
	private $apiurl = 'https://api.xunhupay.com';
	private $appid;
	private $appsecret;
	private $configured;

	function __construct($config){
		$this->configured = self::validConfig($config);
		$config = is_array($config) ? $config : [];
		$this->appid = $config['api_key'] ?? '';
		$this->appsecret = $config['secret_key'] ?? '';
		if(!empty($config['gateway'])) {
			$this->apiurl = $config['gateway'];
		}
	}

	public static function validConfig($config){
		return is_array($config)
			&& is_string($config['api_key'] ?? null) && trim($config['api_key']) !== ''
			&& is_string($config['secret_key'] ?? null) && trim($config['secret_key']) !== ''
			&& (!isset($config['gateway']) || is_string($config['gateway']));
	}

	//发起支付
	public function do_payment($params){
		$path = '/payment/do.html';
		return $this->execute($path, $params);
	}

	//查询订单
	public function query_payment($params){
		$path = '/payment/query.html';
		return $this->execute($path, $params);
	}

	//发起通用请求
	public function execute($path, $params){
		if (!$this->configured) {
			throw new \InvalidArgumentException('请先将配置好商户信息');
		}
		$url = $this->apiurl.$path;
		$publicParams = [
			'appid' => $this->appid,
			'time' => time(),
			'nonce_str' => str_shuffle(time())
		];
		$params = array_merge($publicParams, $params);
		$params['hash'] = $this->generate_hash($params, $this->appsecret);
		$response = $this->curl_post($url, json_encode($params));
		$result = is_string($response) ? json_decode($response, true) : null;
		if(isset($result['errcode']) && $result['errcode']==0){
			if (!$this->verify($result)) {
				throw new \Exception('返回数据签名校验失败');
			}
			return $result;
		}else{
			throw new \Exception($result['errmsg'] ?? '返回数据解析失败');
		}
	}

	public function verify($arr){
		if (!$this->configured || !is_array($arr) || !is_string($arr['hash'] ?? null)) {
			return false;
		}
		foreach ($arr as $value) {
			if ($value !== null && !is_scalar($value)) {
				return false;
			}
		}
		return hash_equals($this->generate_hash($arr, $this->appsecret), $arr['hash']);
	}

	private function curl_post($url, $post, $timeout = 10){
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
		\App\Services\Http\OutboundTls::configure($ch);
		$httpheader[] = "Accept: */*";
		$httpheader[] = "Accept-Language: zh-CN,zh;q=0.8";
		$httpheader[] = "Connection: close";
		$httpheader[] = "Content-Type: application/json; charset=utf-8";
		curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheader);
		curl_setopt($ch, CURLOPT_HEADER, false);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
		$response = curl_exec($ch);
		curl_close($ch);
		return $response;
	}

	private function generate_hash($param, $key){
		ksort($param);
		$signstr = '';
	
		foreach($param as $k => $v){
			if($k != "hash" && $v!=='' && !is_null($v)){
				$signstr .= $k.'='.$v.'&';
			}
		}
		$signstr = substr($signstr,0,-1);
		$sign = md5($signstr.$key);
		return $sign;
	}

}