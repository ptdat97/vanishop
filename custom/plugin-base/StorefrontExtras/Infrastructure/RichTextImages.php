<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use DOMDocument;
use Modules\Catalog\Contracts\MediaUrls;

final class RichTextImages
{
    public function __construct(private readonly MediaUrls $media) {}

    public function resize(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        $document = new DOMDocument;
        $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $nodes = iterator_to_array($document->getElementsByTagName('img'));
        $inputs = array_map(function (\DOMElement $node): int|string {
            $id = (int) $node->getAttribute('data-media-id');

            return $id > 0 ? $id : $node->getAttribute('src');
        }, $nodes);
        $images = $this->media->resized($inputs, ExtrasImageSizes::CONTENT);
        foreach ($nodes as $index => $node) {
            if (! isset($images[$index])) {
                $node->parentNode?->removeChild($node);

                continue;
            }

            $node->setAttribute('src', $images[$index]['url']);
            $node->setAttribute('width', (string) $images[$index]['width']);
            $node->setAttribute('height', (string) $images[$index]['height']);
        }

        $body = $document->getElementsByTagName('body')->item(0);

        return $body === null ? '' : implode('', array_map(fn (\DOMNode $node): string => $document->saveHTML($node) ?: '', iterator_to_array($body->childNodes)));
    }
}
