import { t } from '@admin/i18n';

export type OperationTaskRow = {
    key: string;
    label: string;
    description: string;
    group: string;
    command: string;
    manual_command: string;
    runnable: boolean;
    /** Loại chạy khi bấm "Chạy ngay": chạy luôn trong request hoặc chạy ngầm ở queue `bulk`. */
    run: 'now' | 'background';
    /** Chạy ngầm không giới hạn thời gian (tiến trình tách rời). */
    unlimited: boolean;
    /** Tác vụ không giới hạn thời gian: đường dẫn file log (tương đối thư mục ứng dụng). */
    log: string | null;
    plugin: string | null;
    schedule: string;
    status: string;
    trigger: string | null;
    started_at: string | null;
    duration: string | null;
    failed: boolean;
    waiting_long: boolean;
};

/** Dòng chi tiết của hộp xác nhận "Chạy ngay": tác vụ nào chạy luôn, tác vụ nào chạy ngầm. */
export function operationRunDetails(tasks: OperationTaskRow[]): string[] {
    return (['now', 'background'] as const).flatMap((run) => {
        const names = tasks.filter((task) => task.run === run).map((task) => task.label);

        return names.length === 0 ? [] : [t(`extension::admin.operations_index.run_confirm_${run}`, { tasks: names.join(', ') })];
    });
}

export type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

/** Tông màu của trạng thái tác vụ (nhãn do server dịch). */
export function operationStatusTone(status: string): Tone {
    return (
        ({ ok: 'success', queued: 'info', running: 'info', interrupted: 'warning', failed: 'danger', overdue: 'warning', never: 'neutral' }) as Record<string, Tone>
    )[status] ?? 'neutral';
}

/** Tông màu của kết quả một lượt chạy. */
export function operationRunTone(status: string): Tone {
    return (({ succeeded: 'success', failed: 'danger', skipped: 'warning', running: 'info' }) as Record<string, Tone>)[status] ?? 'neutral';
}
