/** Các ô bản dịch của một ngôn ngữ (chuyên mục: `title` là tên, `body` là mô tả). */
export type ContentTranslation = { title: string; slug: string; excerpt: string; body: string; meta_title: string; meta_description: string };

export type ContentTranslations = Record<string, ContentTranslation>;

/** Bản sao rời khỏi props để form sửa được. */
export function cloneTranslations(source: ContentTranslations): ContentTranslations {
    return Object.fromEntries(Object.entries(source).map(([locale, fields]) => [locale, { ...fields }]));
}
