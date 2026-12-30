<?php

namespace Tests\Unit;

use App\Support\StaleCaches;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

class StaleCachesTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/ribbon-stale-'.uniqid();
        foreach (['bootstrap/cache', 'routes', 'config'] as $directory) {
            mkdir("{$this->base}/{$directory}", 0777, true);
        }
        foreach (['routes/web.php', 'config/app.php', '.env'] as $file) {
            touch("{$this->base}/{$file}", 1000);
        }
        touch($this->base.'/bootstrap/cache/routes-v7.php', 2000);
        touch($this->base.'/bootstrap/cache/config.php', 2000);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->base);

        parent::tearDown();
    }

    private function cached(): array
    {
        StaleCaches::drop($this->base);

        return [is_file($this->base.'/bootstrap/cache/routes-v7.php'), is_file($this->base.'/bootstrap/cache/config.php')];
    }

    public function test_fresh_caches_are_kept(): void
    {
        $this->assertSame([true, true], $this->cached());
    }

    public function test_a_newer_route_file_drops_only_the_route_cache(): void
    {
        touch($this->base.'/routes/web.php', 3000);
        $this->assertSame([false, true], $this->cached());
    }

    public function test_a_newer_env_file_drops_only_the_config_cache(): void
    {
        touch($this->base.'/.env', 3000);
        $this->assertSame([true, false], $this->cached());
    }
}
