<?php
declare(strict_types=1);

// Disposable CLI only. Keys are provided through stdin, never command arguments or reports.
if (PHP_SAPI !== 'cli' || getenv('CWP_TEST_DATABASE') !== 'cwp_test'
    || getenv('CWP_TEST_HOST') !== '127.0.0.1' || getenv('CWP_TEST_USER') !== 'cwp_test'
    || getenv('CWP_LOCAL_ISSUER_PROOF') !== '1') {
    exit(2);
}
$data = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$root = realpath($data['root']);
if (!$root || dirname($root) !== getcwd() || !preg_match('/^ac_local_[0-5]$/D', $data['db'])) {
    exit(2);
}
require $root . '/src/Support/Autoload.php';

use AdultCore\Installer\InstallService;
use AdultCore\Installer\InstallationGate;
use AdultCore\Licensing\CajunWebClient;
use AdultCore\Licensing\LicenseManager;

$verdicts = [];
$client = new CajunWebClient(static function (string $body) use (&$verdicts): array {
    $request = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    $curl = curl_init('http://127.0.0.1:8091/existing/api/validate.php');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_PROXY => '',
    ]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($status !== 200 || !is_string($response)) {
        throw new RuntimeException('Unexpected issuer transport');
    }
    $verdict = json_decode($response, true, 8, JSON_THROW_ON_ERROR);
    if (!is_bool($verdict['authorized'] ?? null)) {
        throw new RuntimeException('Missing issuer verdict');
    }
    $verdicts[] = [$request['product_id'], $request['domain'], $verdict['authorized']];
    return ['status' => $status, 'body' => $response];
});
$fields = [
    'license_key' => $data['key'], 'license_domain' => $data['domain'],
    'db_host' => '127.0.0.1', 'db_port' => (int)getenv('CWP_TEST_PORT'),
    'db_name' => $data['db'], 'db_user' => getenv('CWP_TEST_USER'),
    'db_password' => getenv('CWP_TEST_PASSWORD'),
    'site_name' => 'Disposable QA', 'admin_email' => 'owner@example.invalid',
    'admin_password' => 'Disposable local QA password 2026',
];
$pdo = new PDO('mysql:host=127.0.0.1;port=' . $fields['db_port'] . ';dbname=' . $data['db'],
    $fields['db_user'], $fields['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$countTables = static fn(): int => (int)$pdo->query(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()'
)->fetchColumn();
if ($countTables() !== 0) {
    exit(3);
}

$installer = new InstallService($root, $client);
$state = 'installed';
try {
    $installer->install($fields, $data['edition'] === 'pro' ? 'lite' : 'pro');
} catch (Throwable $error) {
    $message = $error->getMessage();
    if (str_contains($message, 'lacks required capabilities')) {
        $state = 'host-rejected';
    } elseif ($message === 'Unsafe installation lock file.' && !file_exists($root . '/storage')
        && !is_link($root . '/storage')) {
        $state = 'storage-missing';
    } elseif (str_contains($message, 'Unsafe installation lock') || str_contains($message, 'permissions')) {
        $state = 'permissions-rejected';
    } else {
        exit(4);
    }
}
// A host may fail its storage preflight before contacting the issuer. Keep that failure
// recorded and exercise only the signed client resolver as a separate diagnostic.
if (!$verdicts) {
    $resolved = $client->resolve($data['key'], $data['domain']);
    if ($resolved !== ['edition' => $data['edition'], 'term' => $data['term'], 'sku' => $data['sku']]) {
        exit(5);
    }
}
$expected = [];
foreach (CajunWebClient::products() as $sku => $product) {
    $expected[] = [$sku, $data['domain'], $sku === $data['sku']];
}
if (count($expected) !== 6 || $verdicts !== $expected
    || $client->validate($data['key'], 'unregistered.example', $data['sku']) !== 'denied') {
    exit(6);
}
$tables = $countTables();
if ($state === 'installed') {
    $manager = new LicenseManager($root, $client);
    $config = $manager->config();
    $gate = new InstallationGate($root);
    if ($config['sku'] !== $data['sku'] || $config['edition'] !== $data['edition']
        || $config['term'] !== $data['term']
        || $pdo->query('SELECT edition FROM ac_installations WHERE id=1')->fetchColumn() !== $data['edition']
        || $gate->status() !== InstallationGate::CLEANUP_REQUIRED
        || !rename($root . '/install', $root . '/install-removed-fixture')
        || $gate->status() !== InstallationGate::READY || $manager->status($data['domain']) !== 'valid'
        || (fileperms($root . '/config/license.php') & 0077) !== 0) {
        exit(7);
    }
} elseif ($tables !== 0 || file_exists($root . '/config/license.php')) {
    exit(8);
}
echo json_encode(['identical' => true, 'denials' => 6, 'installer' => $state, 'tables' => $tables],
    JSON_THROW_ON_ERROR);
