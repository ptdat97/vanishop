<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Mail;

/**
 * Đọc nội dung chữ của email thành các khối để dựng HTML, theo cách mẫu tin đang viết: dòng `- …` là danh sách, dòng kết thúc
 * bằng link của cửa hàng (`Xem đơn: https://…`) là nút, phần sau dòng chỉ có `—` là chữ nhỏ cuối thư. Còn lại là đoạn văn.
 *
 * Chữ có thể do khách nhập (tên, lý do trả hàng), nên chỉ link tới host của cửa hàng mới thành nút. Lớp này trả chữ thô; view
 * chịu trách nhiệm escape.
 *
 * @phpstan-type Segment array{text: string, url: string|null}
 * @phpstan-type Block array{type: 'text'|'small', segments: list<Segment>}|array{type: 'list', items: list<string>}|array{type: 'button', label: string|null, hint: string|null, url: string, primary: bool}
 */
final class MailBody
{
    private const string URL = 'https?:\/\/[^\s<>"\'\\\\]+';

    /** Nhãn dài hơn thì giữ thành câu văn, nút dùng nhãn chung. */
    private const int MAX_LABEL = 30;

    /**
     * @param  list<string>  $storeHosts  host của cửa hàng, chữ thường
     * @return list<Block>
     */
    public static function blocks(string $text, array $storeHosts): array
    {
        $blocks = [];
        $small = false;
        $primary = true;
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($line === '—') {
                $small = true;

                continue;
            }
            if ($small) {
                $blocks[] = ['type' => 'small', 'segments' => self::segments($line)];

                continue;
            }
            if (str_starts_with($line, '- ')) {
                $last = array_key_last($blocks);
                if ($last !== null && $blocks[$last]['type'] === 'list') {
                    $blocks[$last]['items'][] = substr($line, 2);
                } else {
                    $blocks[] = ['type' => 'list', 'items' => [substr($line, 2)]];
                }

                continue;
            }

            $link = self::storeLink($line, $storeHosts);
            if ($link === null) {
                $blocks[] = ['type' => 'text', 'segments' => self::segments($line)];

                continue;
            }
            if ($link['before'] !== '') {
                $blocks[] = ['type' => 'text', 'segments' => self::segments($link['before'])];
            }
            $blocks[] = ['type' => 'button', 'label' => $link['label'], 'hint' => $link['hint'], 'url' => $link['url'], 'primary' => $primary];
            $primary = false;
        }

        return $blocks;
    }

    /**
     * Dòng chỉ có link, hoặc `<câu trước.> <nhãn> (<ghi chú>): <link>`.
     *
     * @param  list<string>  $storeHosts
     * @return array{before: string, label: string|null, hint: string|null, url: string}|null
     */
    private static function storeLink(string $line, array $storeHosts): ?array
    {
        if (preg_match('/^(?:(?<label>.+):\s+)?(?<url>'.self::URL.')$/u', $line, $match) !== 1
            || ! in_array(strtolower((string) parse_url($match['url'], PHP_URL_HOST)), $storeHosts, true)) {
            return null;
        }
        $label = $match['label'];
        if ($label === '') {
            return ['before' => '', 'label' => null, 'hint' => null, 'url' => $match['url']];
        }

        $before = '';
        if (preg_match('/^(?<before>.+[.!?])\s+(?<label>.+)$/u', $label, $parts) === 1) {
            ['before' => $before, 'label' => $label] = $parts;
        }
        $hint = null;
        if (preg_match('/^(?<label>.+?)\s*\((?<hint>[^()]+)\)$/u', $label, $parts) === 1) {
            ['label' => $label, 'hint' => $hint] = $parts;
        }
        if (mb_strlen($label) > self::MAX_LABEL) {
            return ['before' => $match['label'].':', 'label' => null, 'hint' => null, 'url' => $match['url']];
        }

        return ['before' => $before, 'label' => $label, 'hint' => $hint, 'url' => $match['url']];
    }

    /**
     * @return list<Segment>
     */
    private static function segments(string $line): array
    {
        $segments = [];
        foreach (preg_split('/('.self::URL.')/u', $line, flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('/^'.self::URL.'$/u', $part) !== 1) {
                $segments[] = ['text' => $part, 'url' => null];

                continue;
            }
            // Dấu câu ngay sau link thuộc về câu văn.
            $url = rtrim($part, '.,;:!?)');
            $segments[] = ['text' => $url, 'url' => $url];
            if ($url !== $part) {
                $segments[] = ['text' => substr($part, strlen($url)), 'url' => null];
            }
        }

        return $segments;
    }
}
