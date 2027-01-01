<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Modules\Extension\Application\Setup\CommandLinePhp;
use Modules\Extension\Application\Setup\Installer;
use Modules\Extension\Application\Setup\InstallerBusy;
use Modules\Extension\Application\Setup\SetupInput;
use Modules\Extension\Application\Setup\SetupProblem;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\InstallState;
use Throwable;

/**
 * Trang cài đặt trên trình duyệt (production §4.0). Chạy ngoài nhóm `web`: chưa có APP_KEY và database nên không có phiên.
 * Trình duyệt giữ thông tin đã nhập và gửi lại ở từng bước; mỗi bước là một request vì bước sau cần `.env` do bước trước ghi.
 */
final class InstallController
{
    private const array STEPS = ['configure', 'database', 'finish'];

    public function show(Request $request, Installer $installer, CommandLinePhp $commandLine): Response
    {
        $this->open($request);
        $problems = $installer->requirements();
        if ($request->getBaseUrl() !== '') {
            // Document root trỏ vào thư mục mã nguồn: ai cũng tải được `.env`.
            array_unshift($problems, __('extension::install.wrong_document_root', ['path' => public_path()]));
        }

        return response()
            ->view('extension::install', [
                'problems' => $problems,
                // Chỉ lấy đường dẫn: APP_URL chưa đặt nên địa chỉ đầy đủ còn trỏ về localhost.
                'script' => $problems === [] ? parse_url(Vite::asset('modules/Extension/resources/js/install.js'), PHP_URL_PATH) : null,
                'url' => $request->getSchemeAndHttpHost(),
                'adminPath' => Installer::suggestAdminPath(),
                'resuming' => $installer->isConfigured(),
                'hasPlugins' => $installer->recommendedPlugins() !== [],
                'cliProblem' => $commandLine->problem($this->phpCommand()),
                'root' => base_path(),
                'php' => $this->phpCommand(),
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function run(Request $request, Installer $installer): JsonResponse
    {
        $this->open($request);
        $step = $request->input('step');
        abort_unless(in_array($step, self::STEPS, true), 404);
        foreach (['set_time_limit' => 0, 'ignore_user_abort' => true] as $function => $value) {
            if (function_exists($function)) {
                $function($value);
            }
        }

        try {
            return response()->json($installer->exclusively(fn (): array => $this->step($step, $request, $installer)));
        } catch (InstallerBusy) {
            return response()->json(['message' => __('extension::install.busy')], 423);
        } catch (SetupProblem $problem) {
            return response()->json(['message' => $problem->getMessage()], 422);
        } catch (Throwable $exception) {
            report($exception);

            // Người cài cần nguyên nhân thật (thiếu quyền MySQL, hết dung lượng…) và chưa có Admin để xem log.
            return response()->json(['message' => __('extension::install.failed', ['error' => $exception->getMessage()])], 500);
        }
    }

    /** PHP dòng lệnh cùng phiên bản với web; open_basedir che mất file nên khi đó tin PHP_BINDIR. */
    private function phpCommand(): string
    {
        $php = PHP_BINDIR.'/php';

        return (string) ini_get('open_basedir') !== '' || is_file($php) ? $php : 'php';
    }

    private function open(Request $request): void
    {
        abort_unless(InstallState::isOpen(), 404);
        // Chưa có `.env` nên chưa có ngôn ngữ cửa hàng: theo trình duyệt, không khớp thì lấy ngôn ngữ bật sẵn đầu tiên.
        $locales = array_values(array_unique([...(array) config('vanishop.locale.supported'), ...InstalledLocales::codes()]));
        app()->setLocale((string) $request->getPreferredLanguage($locales));
    }

    /** @return array<string, mixed> */
    private function step(string $step, Request $request, Installer $installer): array
    {
        $input = SetupInput::from($request->all());
        if ($installer->isConfigured() && ! $installer->ownsConfiguration($input)) {
            throw new SetupProblem(__('extension::install.other_database'));
        }
        if ($step === 'configure') {
            InstallState::begin();
            $installer->configure($input, $installer->recommendedPlugins());

            return ['ok' => true];
        }
        if (! $installer->isConfigured()) {
            throw new SetupProblem(__('extension::install.not_configured'));
        }
        if ($step === 'database') {
            $installer->installDatabase();

            return ['ok' => true];
        }

        $installer->createOwner($input);
        $installer->setAdminPath($input->adminPath);
        $linked = $installer->linkStorage();
        InstallState::finish();

        return ['ok' => true, 'url' => $input->url, 'storage_linked' => $linked];
    }
}
