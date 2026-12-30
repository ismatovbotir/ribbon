<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class RouteNamesTest extends TestCase
{
    public function test_every_route_name_used_in_the_code_exists(): void
    {
        $files = Finder::create()->files()->name('*.php')->in([app_path(), resource_path('views'), base_path('routes'), config_path()]);
        $checked = 0;

        foreach ($files as $file) {
            // Not `->route('param')`, which reads a parameter of the current route.
            preg_match_all('/(?:(?<!->)\broute|toRoute|redirectRoute|[sS]ignedRoute)\(\s*([\'"])([^\'"]+)\1\s*[,)]/', $file->getContents(), $matches);

            foreach ($matches[2] as $name) {
                $this->assertTrue(Route::has($name), "Route [{$name}] is used in {$file->getRelativePathname()} but not defined.");
                $checked++;
            }
        }

        $this->assertGreaterThan(50, $checked);
    }

    public function test_every_route_points_to_an_existing_class(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (is_string($uses = $route->getAction('uses'))) {
                $this->assertTrue(class_exists(explode('@', $uses)[0]), "{$route->uri()}: {$uses}");
            }
        }
    }
}
