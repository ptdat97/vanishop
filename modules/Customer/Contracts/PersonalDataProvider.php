<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.customer.personal_data`, L161): module và plugin góp phần dữ liệu mình giữ vào bản sao dữ liệu
 * cá nhân của khách (file Excel, `GET /me/export` → `sections`). Bên nào lưu dữ liệu gắn với khách thì khai ở đây và xoá nó
 * khi nhận `CustomerAnonymized`.
 *
 * Khách đọc được mọi dòng trả về: không đưa ghi chú nội bộ của nhân viên về việc xử lý, token, mã một lần; số tài khoản phải
 * che. Ném lỗi thì cả lần xuất báo lỗi, vì file thiếu dữ liệu mà không báo là trả lời sai cho khách.
 *
 * Đăng ký: `$this->contribute(PersonalDataProvider::TAG, MyPersonalData::class)` trong PluginServiceProvider.
 */
#[PluginApi]
interface PersonalDataProvider
{
    public const string TAG = 'vani.customer.personal_data';

    /** Mã ổn định của phần; plugin dùng id của mình (vd. `vani.loyalty`), khách thấy tên tính năng (`loyalty`, ADR-065). */
    public function code(): string;

    /** Tên phần theo ngôn ngữ hiện tại. */
    public function label(): string;

    /**
     * Mọi dữ liệu của khách, không cắt bớt; không có thì trả mảng rỗng.
     *
     * @return list<PersonalDataEntry>
     */
    public function entries(int $customerId): array;
}
