<?php

use Modules\Shared\Contracts\PluginApi;

/*
| Dùng chung cho các test kiến trúc về API công khai (PublicApiSnapshotTest, PluginApiSnapshotTest, ArchitectureTest R5).
*/

if (! defined('PLUGIN_PUBLIC_SUPPORT')) {
    /** Class hỗ trợ ngoài Contracts/Events mà plugin được dùng: giờ/ngôn ngữ/tiền/URL của cửa hàng và facade hook. */
    define('PLUGIN_PUBLIC_SUPPORT', [
        'Modules\\Extension\\Facades\\Hook',
        // Kết quả thao tác hàng loạt: mục bị bỏ qua kèm lý do (L104).
        'Modules\\Shared\\Http\\BulkResult',
        // Phân trang chung của danh sách Admin (số dòng/trang, props cho Pagination.vue).
        'Modules\\Shared\\Http\\ListPage',
        // Sắp xếp theo cột của danh sách Admin (DataTable `sortable`, L100).
        'Modules\\Shared\\Http\\ListSort',
        // Địa chỉ của đơn thành các dòng để in chứng từ (theo khuôn chung mọi nước).
        'Modules\\Shared\\Support\\AddressLines',
        // Dữ liệu tạm phải giữ tới khi hết hạn (bản xem trước khi nhập file), không mất khi cache:clear.
        'Modules\\Shared\\Support\\DurableCache',
        'Modules\\Shared\\Support\\LocalizedUrls',
        'Modules\\Shared\\Support\\MoneyFormatter',
        // EP v3 X1: plugin đọc file tải lên qua adminTool (nhập sao kê, nhập tồn…).
        'Modules\\Shared\\Support\\SpreadsheetRows',
        'Modules\\Shared\\Support\\StoreClock',
        'Modules\\Shared\\Support\\StoreLocale',
    ]);
}

function publicApiSignature(ReflectionParameter $parameter): string
{
    $type = $parameter->getType() === null ? '' : $parameter->getType().' ';

    return $type.($parameter->isVariadic() ? '...' : '').'$'.$parameter->getName().($parameter->isDefaultValueAvailable() ? ' = '.var_export($parameter->getDefaultValue(), true) : '');
}

function publicApiLines(ReflectionClass $class): array
{
    $kind = $class->isInterface() ? 'interface' : ($class->isEnum() ? 'enum' : ($class->isAbstract() ? 'abstract class' : 'class'));
    $lines = ["{$kind} {$class->getName()}".($class->getParentClass() ? ' extends '.$class->getParentClass()->getName() : '')];

    foreach ($class->getReflectionConstants() as $constant) {
        if ($constant->isPublic() && $constant->getDeclaringClass()->getName() === $class->getName()) {
            $lines[] = "  const {$constant->getName()} = ".var_export($constant->getValue(), true);
        }
    }

    $isPluginBase = $class->getName() === PluginServiceProvider::class;
    foreach ($class->getMethods() as $method) {
        $visible = $method->isPublic() || ($isPluginBase && $method->isProtected());
        if (! $visible || $method->getDeclaringClass()->getName() !== $class->getName()) {
            continue;
        }
        $parameters = implode(', ', array_map('publicApiSignature', $method->getParameters()));
        $return = $method->getReturnType() === null ? '' : ': '.$method->getReturnType();
        $lines[] = '  '.($method->isStatic() ? 'static ' : '').($method->isProtected() ? 'protected ' : '')."{$method->getName()}({$parameters}){$return}";
    }

    return $lines;
}

/**
 * Class `Contracts`/`Events` mang #[PluginApi] — API cho plugin (ADR-048).
 *
 * @return array<string, string> tên class => stable|experimental
 */
function pluginApiClasses(): array
{
    $classes = [];
    $modulesPath = rtrim(str_replace('\\', '/', base_path('modules')), '/').'/';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('modules'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', (string) $file);
        if (! str_ends_with($path, '.php') || preg_match('#/modules/[^/]+/(Contracts|Events)/#', $path) !== 1) {
            continue;
        }
        $class = 'Modules\\'.str_replace(['/', '.php'], ['\\', ''], substr($path, strlen($modulesPath)));
        if (! class_exists($class) && ! interface_exists($class) && ! enum_exists($class)) {
            continue;
        }
        $attributes = (new ReflectionClass($class))->getAttributes(PluginApi::class);
        if ($attributes !== []) {
            $classes[$class] = $attributes[0]->newInstance()->stability;
        }
    }
    ksort($classes);

    return $classes;
}

/**
 * Hàm toàn cục cho view (modules/helpers.php, ADR-037) cũng là API cho plugin: tên hàm => chữ ký.
 *
 * @return array<string, string>
 */
function publicApiHelpers(): array
{
    $lines = [];
    foreach (get_defined_functions()['user'] as $function) {
        $reflection = new ReflectionFunction($function);
        if ($reflection->getFileName() === base_path('modules/helpers.php')) {
            $lines[$reflection->getName()] = "function {$reflection->getName()}(".implode(', ', array_map('publicApiSignature', $reflection->getParameters())).'): '.$reflection->getReturnType();
        }
    }
    ksort($lines);

    return $lines;
}

/**
 * Giai đoạn dev (vanishop.contract_stage, ADR-055): snapshot vẫn kiểm hợp đồng, nhưng không bắt tăng version.
 */
function contractStageIsDev(): bool
{
    return config('vanishop.contract_stage') !== 'stable';
}
