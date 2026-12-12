<?php

use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../Fixtures/FixturePlugins.php';
require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

describe('tài nguyên tĩnh plugin', function () {
    beforeEach(function () {
        $this->root = FixturePlugins::install(['Widget' => ['id' => 'fixture.widget', 'name' => ['vi' => 'Tiện ích', 'en' => 'Widget'], 'assets' => 'public', 'author' => 'Lan']]);
        File::ensureDirectoryExists("{$this->root}/Widget/public/css");
        File::put("{$this->root}/Widget/public/css/widget.css", 'body{color:red}');
        File::put("{$this->root}/Widget/public/evil.php", '<?php echo 1;');
        $this->public = storage_path('framework/testing/public-plugins-'.uniqid());
        app()->instance(PluginAssets::class, new PluginAssets($this->public, 'https://shop.test/plugins'));
        app(CurrentContext::class)->set(ContextScope::system('test'));
        $this->plugins = app(PluginManager::class);
    });

    afterEach(function () {
        File::deleteDirectory($this->root);
        File::deleteDirectory($this->public);
    });

    it('bật plugin → publish tên file có hash, không publish PHP; PluginDirectory::asset trả URL; gỡ thì xoá', function () {
        $this->plugins->install('fixture.widget');
        expect(app(PluginDirectory::class)->asset('fixture.widget', 'css/widget.css'))->toBeNull();

        $this->plugins->enable('fixture.widget');
        $hash = substr(hash('sha256', 'body{color:red}'), 0, 10);
        expect(app(PluginDirectory::class)->asset('fixture.widget', 'css/widget.css'))->toBe("https://shop.test/plugins/fixture.widget/css/widget.{$hash}.css")
            ->and(File::get("{$this->public}/fixture.widget/css/widget.{$hash}.css"))->toBe('body{color:red}')
            ->and(File::glob("{$this->public}/fixture.widget/*.php"))->toBe([])
            ->and(app(PluginDirectory::class)->asset('fixture.widget', 'evil.php'))->toBeNull()
            ->and(app(PluginDirectory::class)->find('fixture.widget'))->toMatchObject(['id' => 'fixture.widget', 'name' => 'Tiện ích', 'version' => '1.0.0', 'enabled' => true, 'author' => 'Lan'])
            ->and(app(PluginDirectory::class)->find('khong.co'))->toBeNull();

        $this->plugins->disable('fixture.widget');
        expect(app(PluginDirectory::class)->find('fixture.widget')->enabled)->toBeFalse();
        $this->plugins->uninstall('fixture.widget');
        expect(is_dir("{$this->public}/fixture.widget"))->toBeFalse();
    });

    it('publish lại: thay trọn bản cũ (file đổi → hash mới, file cũ biến mất), không để lại thư mục tạm', function () {
        $this->plugins->install('fixture.widget');
        $this->plugins->enable('fixture.widget');
        $old = app(PluginDirectory::class)->asset('fixture.widget', 'css/widget.css');
        File::put("{$this->root}/Widget/public/css/widget.css", 'body{color:blue}');

        $this->artisan('vani:plugin:cache')->assertSuccessful();

        $hash = substr(hash('sha256', 'body{color:blue}'), 0, 10);
        expect(File::files("{$this->public}/fixture.widget/css"))->toHaveCount(1)
            ->and(is_file("{$this->public}/fixture.widget/css/widget.{$hash}.css"))->toBeTrue()
            ->and(app(PluginDirectory::class)->asset('fixture.widget', 'css/widget.css'))->not->toBe($old)
            ->and(File::glob("{$this->public}/*.tmp-*"))->toBe([]);
    });

    it('release mới chưa có public/plugins: vani:plugin:cache publish lại cho plugin được nạp, xoá thư mục plugin khác', function () {
        $this->plugins->install('fixture.widget');
        $this->plugins->enable('fixture.widget');
        File::deleteDirectory($this->public);
        File::ensureDirectoryExists("{$this->public}/fixture.cu");

        $this->artisan('vani:plugin:cache')->assertSuccessful();

        expect(app(PluginDirectory::class)->asset('fixture.widget', 'css/widget.css'))->not->toBeNull()
            ->and(is_dir("{$this->public}/fixture.cu"))->toBeFalse();
    });
});
