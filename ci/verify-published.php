<?php
declare(strict_types=1);

use Composer\InstalledVersions;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\{RequestInterface, ResponseInterface};
use SDKClient\{ContentType, Methods};
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiClient, Connector};
use SDKRuntime\Attributes\{Required, Wire};
use SDKRuntime\Models\DTO;
use SDKRuntime\Request\QueryParams;
use TypedArray\TypedCollection;

$tag = $argv[1] ?? throw new RuntimeException('Missing release tag.');
if ($tag === '--preflight') {
    $manifest = json_decode(file_get_contents(__DIR__ . '/../composer.json'), true, flags: JSON_THROW_ON_ERROR);
    if (($manifest['minimum-stability'] ?? 'stable') !== 'stable') {
        throw new RuntimeException('Stable releases require stable dependency resolution.');
    }
    foreach ($manifest['require'] as $name => $constraint) {
        if (preg_match('/\bdev\b/i', $constraint)) {
            throw new RuntimeException("Replace the development constraint for $name before publishing.");
        }
    }
    exit(0);
}

$expected = $argv[2] ?? throw new RuntimeException('Missing expected commit.');
$directory = sys_get_temp_dir() . '/runtime-published-' . bin2hex(random_bytes(8));
mkdir($directory, 0700, true);
file_put_contents($directory . '/composer.json', json_encode([
    'name' => 'example/published-runtime-smoke',
    'repositories' => [['type' => 'vcs', 'url' => 'https://github.com/sdk-generator/sdk-runtime', 'no-api' => true]],
    'require' => ['sdk-generator/sdk-runtime' => ltrim($tag, 'v')],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
passthru('composer install --no-interaction --no-plugins --no-scripts --prefer-dist --no-progress --working-dir='
    . escapeshellarg($directory), $status);
if ($status !== 0) {
    throw new RuntimeException('Published runtime Composer installation failed.');
}
require $directory . '/vendor/autoload.php';
if (InstalledVersions::getReference('sdk-generator/sdk-runtime') !== $expected) {
    throw new RuntimeException('Installed runtime does not match the immutable release commit.');
}

final class Product extends DTO
{
    #[Required, Wire('display-name')]
    public string $name;
}

final class Products extends TypedCollection
{
    protected Product $type;
}

final class Catalog
{
    use ApiClient;

    public static function search(): Products
    {
        $query = new class(['codes' => ['a,b', 'x y']]) extends QueryParams {
            protected const array CSV = ['codes'];
        };
        return self::call(
            Methods::POST, '/search', [200 => Products::class], query: $query,
            body: ['name' => 'a b', 'ids' => [1, 2]], contentType: ContentType::FORM,
        ) ?? throw new RuntimeException('Missing response body.');
    }
}

$transport = new class implements Transport {
    public function send(RequestInterface $request, bool $stream = false): ResponseInterface
    {
        if ($request->getMethod() !== 'POST'
            || (string) $request->getUri() !== 'https://example.test/api/search?codes=a%2Cb,x%20y'
            || (string) $request->getBody() !== 'name=a+b&ids=1&ids=2') {
            throw new RuntimeException('Installed runtime request encoding failed.');
        }
        return new Response(200, ['Content-Type' => ContentType::JSON], '[{"display-name":"Ana"}]');
    }
};
Catalog::connect(new Connector('https://example.test/api', transport: $transport));
if (Catalog::search()[0]->payload() != (object) ['display-name' => 'Ana']) {
    throw new RuntimeException('Installed runtime DTO round trip failed.');
}
echo "PUBLISHED_RUNTIME_INSTALL_OK ", $tag, " ", $expected, PHP_EOL;
