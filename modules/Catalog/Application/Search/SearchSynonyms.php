<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Text\VietnameseText;

/**
 * Từ đồng nghĩa của tìm kiếm storefront (Admin → Sản phẩm → Từ đồng nghĩa). Lưu ở `core`/`catalog.search_synonyms` =
 * list<list<string>>, mỗi nhóm là các cách gọi thay thế được cho nhau ("đầm", "váy liền"). So khớp không phân biệt dấu, theo
 * trọn từ khách gõ.
 */
final class SearchSynonyms
{
    public const string SETTING = 'catalog.search_synonyms';

    private const int MAX_GROUPS = 200;

    private const int MAX_PHRASES = 12;

    private const int MAX_LENGTH = 60;

    public function __construct(private readonly Settings $settings, private readonly ListingCacheVersion $version) {}

    /** Mỗi nhóm một dòng, các từ cách nhau bằng dấu phẩy. */
    public function text(): string
    {
        return implode("\n", array_map(fn (array $group): string => implode(', ', $group), $this->groups()));
    }

    /**
     * @throws ValidationException
     */
    public function save(string $text): int
    {
        $groups = [];
        $seen = [];
        foreach (preg_split('/\R/', $text) ?: [] as $index => $line) {
            $phrases = [];
            foreach (explode(',', $line) as $phrase) {
                $phrase = trim((string) preg_replace('/\s+/u', ' ', $phrase));
                $key = VietnameseText::normalize($phrase);
                if ($key === '' || isset($phrases[$key])) {
                    continue;
                }
                if (isset($seen[$key])) {
                    $this->reject('synonyms_duplicate', $index + 1, ['phrase' => $phrase]);
                }
                if (mb_strlen($phrase) > self::MAX_LENGTH) {
                    $this->reject('synonyms_phrase_too_long', $index + 1, ['max' => self::MAX_LENGTH]);
                }
                $phrases[$key] = $phrase;
            }
            if ($phrases === []) {
                continue;
            }
            if (count($phrases) < 2 || count($phrases) > self::MAX_PHRASES) {
                $this->reject('synonyms_group_size', $index + 1, ['max' => self::MAX_PHRASES]);
            }
            $seen += $phrases;
            $groups[] = array_values($phrases);
        }
        if (count($groups) > self::MAX_GROUPS) {
            throw ValidationException::withMessages(['synonyms' => __('catalog::messages.synonyms_too_many', ['max' => self::MAX_GROUPS])]);
        }

        $this->settings->set('core', self::SETTING, $groups);
        // Số đếm và bộ lọc đã nhớ theo từ khoá không còn đúng.
        $this->version->bump();

        return count($groups);
    }

    /**
     * Từ khoá → các điều kiện phải cùng đúng; mỗi điều kiện là các cách viết (chỉ cần một), mỗi cách viết là các từ phải
     * cùng có. "đầm đen" → [[[dam], [vay, lien]], [[den]]].
     *
     * @return list<list<list<string>>>
     */
    public function expand(string $text): array
    {
        $normalized = VietnameseText::normalize($text);
        $words = $normalized === '' ? [] : explode(' ', $normalized);
        $groups = $words === [] ? [] : $this->normalizedGroups();
        $longest = max([1, ...array_map(fn (array $group): int => max(array_map(count(...), $group)), $groups)]);

        $clauses = [];
        for ($at = 0; $at < count($words); $at += $length) {
            $length = 1;
            $alternatives = [[$words[$at]]];
            // Cụm dài khớp trước: "váy liền" không bị hiểu là "váy".
            for ($try = min($longest, count($words) - $at); $try >= 1; $try--) {
                $phrase = array_slice($words, $at, $try);
                $group = array_find($groups, fn (array $group): bool => in_array($phrase, $group, true));
                if ($group !== null) {
                    [$length, $alternatives] = [$try, $group];
                    break;
                }
            }
            $clauses[] = $alternatives;
        }

        return array_values(array_unique($clauses, SORT_REGULAR));
    }

    /**
     * Cách gọi khác của trọn cụm từ khách gõ, đã bỏ dấu.
     *
     * @return list<string>
     */
    public function alternatives(string $text): array
    {
        $phrase = VietnameseText::normalize($text);
        foreach ($this->normalizedGroups() as $group) {
            $phrases = array_map(fn (array $words): string => implode(' ', $words), $group);
            if (in_array($phrase, $phrases, true)) {
                return array_values(array_diff($phrases, [$phrase]));
            }
        }

        return [];
    }

    /**
     * @return list<list<string>>
     */
    private function groups(): array
    {
        $stored = $this->settings->get('core', self::SETTING);

        return is_array($stored) ? $stored : [];
    }

    /**
     * @return list<list<list<string>>>
     */
    private function normalizedGroups(): array
    {
        return array_map(fn (array $group): array => array_map(fn (string $phrase): array => explode(' ', VietnameseText::normalize($phrase)), $group), $this->groups());
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function reject(string $key, int $line, array $replace): never
    {
        throw ValidationException::withMessages(['synonyms' => __("catalog::messages.{$key}", ['line' => $line, ...$replace])]);
    }
}
