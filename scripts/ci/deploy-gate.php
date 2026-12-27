<?php

/*
| Kiểm CI của một commit có đạt để deploy không, từ phản hồi GitHub "list workflow runs" (STDIN). Gọi qua deploy-gate.sh,
| một lần cho mỗi repo.
| Chỉ nhận lượt CI do push lên main của đúng SHA đó: lượt của pull request chạy workflow do nhánh ngoài sửa được.
| Không chắc chắn (không đọc được, chưa có lượt, đang chạy) → từ chối.
*/

$sha = $argv[1] ?? '';
$reject = function (string $reason) use ($sha): never {
    fwrite(STDERR, "KHÔNG deploy {$sha}: {$reason}\n");
    exit(1);
};

if (preg_match('/^[0-9a-f]{40}$/', $sha) !== 1) {
    $reject('cần SHA đủ 40 ký tự.');
}

$response = json_decode((string) stream_get_contents(STDIN), true);
if (! is_array($response) || ! is_array($response['workflow_runs'] ?? null)) {
    $reject('không đọc được kết quả CI từ GitHub.');
}

$runs = array_values(array_filter($response['workflow_runs'], fn (mixed $run): bool => is_array($run)
    && ($run['head_sha'] ?? null) === $sha && ($run['event'] ?? null) === 'push' && ($run['head_branch'] ?? null) === 'main'));
if ($runs === []) {
    $reject('chưa có lượt CI nào trên main cho commit này.');
}

usort($runs, fn (array $a, array $b): int => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));
$run = $runs[0];
$url = $run['html_url'] ?? '';
if (($run['status'] ?? null) !== 'completed') {
    $reject("CI chưa chạy xong, đợi rồi thử lại. {$url}");
}
if (($run['conclusion'] ?? null) !== 'success') {
    $reject('CI không đạt ('.($run['conclusion'] ?? 'không rõ')."). {$url}");
}

echo "CI đạt {$sha}. {$url}\n";
