export type OperationTaskRow = {
    key: string;
    label: string;
    description: string;
    group: string;
    command: string;
    manual_command: string;
    runnable: boolean;
    /** Tác vụ chạy nền: đường dẫn file log (tương đối thư mục ứng dụng); null = chạy trong job. */
    background: string | null;
    plugin: string | null;
    schedule: string;
    status: string;
    trigger: string | null;
    started_at: string | null;
    duration: string | null;
    failed: boolean;
    waiting_long: boolean;
};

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
