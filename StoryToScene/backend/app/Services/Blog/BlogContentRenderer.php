<?php

namespace App\Services\Blog;

use App\Support\Slug;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Render nội dung bài viết (Markdown) thành HTML an toàn, sẵn sàng hiển thị và tối ưu SEO.
 *
 * - HTML thô trong Markdown bị loại bỏ, link nguy hiểm (javascript:, data:…) bị chặn → chống XSS.
 * - H1 trong nội dung bị hạ thành H2 (H1 duy nhất của trang là tiêu đề bài).
 * - H2/H3 được gắn id → Mục lục (Table of Contents) + link neo.
 * - Ảnh: lazy-load, decoding async; ảnh đứng riêng có title → <figure> + <figcaption>.
 * - Link ngoài: mở tab mới, rel="noopener noreferrer".
 * - Tự chèn internal link tới bài liên quan theo focus keyword (tối đa 3 link / bài).
 */
class BlogContentRenderer
{
    private const MAX_AUTO_LINKS = 3;

    public function __construct(private readonly ?string $siteHost = null) {}

    /**
     * @param  array<int, array{keyword: string, url: string, title: string}>  $linkTargets
     * @return array{html: string, toc: array<int, array{id: string, text: string, level: int}>, images: array<int, array{src: string, alt: string}>}
     */
    public function render(string $markdown, array $linkTargets = []): array
    {
        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);

        $html = trim((string) $converter->convert($markdown));
        if ($html === '') {
            return ['html' => '', 'toc' => [], 'images' => []];
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__blog_root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();

        $root = $doc->getElementById('__blog_root');
        if (! $root) {
            return ['html' => $html, 'toc' => [], 'images' => []];
        }

        $xpath = new DOMXPath($doc);

        $this->demoteH1($doc, $xpath);
        $toc = $this->processHeadings($xpath);
        $images = $this->processImages($doc, $xpath);
        $this->processLinks($xpath);
        $this->wrapTables($doc, $xpath);
        $this->insertInternalLinks($doc, $xpath, $linkTargets);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return ['html' => trim($out), 'toc' => $toc, 'images' => $images];
    }

    private function demoteH1(DOMDocument $doc, DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//h1')) as $h1) {
            $h2 = $doc->createElement('h2');
            while ($h1->firstChild) {
                $h2->appendChild($h1->firstChild);
            }
            $h1->parentNode->replaceChild($h2, $h1);
        }
    }

    /** @return array<int, array{id: string, text: string, level: int}> */
    private function processHeadings(DOMXPath $xpath): array
    {
        $toc = [];
        $used = [];

        /** @var DOMElement $heading */
        foreach ($xpath->query('//h2 | //h3 | //h4') as $heading) {
            $text = trim(preg_replace('/\s+/u', ' ', $heading->textContent) ?? '');
            if ($text === '') {
                continue;
            }

            $base = Slug::make($text, 80) ?: 'muc';
            $id = $base;
            $n = 2;
            while (isset($used[$id])) {
                $id = "{$base}-{$n}";
                $n++;
            }
            $used[$id] = true;
            $heading->setAttribute('id', $id);

            $level = (int) substr($heading->nodeName, 1);
            if ($level <= 3) {
                $toc[] = ['id' => $id, 'text' => $text, 'level' => $level];
            }
        }

        return $toc;
    }

    /** @return array<int, array{src: string, alt: string}> */
    private function processImages(DOMDocument $doc, DOMXPath $xpath): array
    {
        $images = [];

        /** @var DOMElement $img */
        foreach (iterator_to_array($xpath->query('//img')) as $img) {
            $img->setAttribute('loading', 'lazy');
            $img->setAttribute('decoding', 'async');
            $alt = trim($img->getAttribute('alt'));
            $img->setAttribute('alt', $alt);
            $images[] = ['src' => $img->getAttribute('src'), 'alt' => $alt];

            // Ảnh đứng một mình trong đoạn văn → <figure>, title (nếu có) làm chú thích.
            $parent = $img->parentNode;
            if ($parent instanceof DOMElement && $parent->nodeName === 'p' && $this->isOnlyMeaningfulChild($parent, $img)) {
                $figure = $doc->createElement('figure');
                $caption = trim($img->getAttribute('title'));
                $img->removeAttribute('title');
                $figure->appendChild($img);
                if ($caption !== '') {
                    $figcaption = $doc->createElement('figcaption');
                    $figcaption->appendChild($doc->createTextNode($caption));
                    $figure->appendChild($figcaption);
                }
                $parent->parentNode->replaceChild($figure, $parent);
            }
        }

        return $images;
    }

    private function isOnlyMeaningfulChild(DOMElement $parent, DOMNode $node): bool
    {
        foreach ($parent->childNodes as $child) {
            if ($child === $node) {
                continue;
            }
            if ($child instanceof DOMText && trim($child->textContent) === '') {
                continue;
            }

            return false;
        }

        return true;
    }

    private function processLinks(DOMXPath $xpath): void
    {
        /** @var DOMElement $a */
        foreach ($xpath->query('//a[@href]') as $a) {
            $href = $a->getAttribute('href');
            $host = parse_url($href, PHP_URL_HOST);
            $isExternal = is_string($host) && $host !== '' && $host !== $this->siteHost;
            if ($isExternal) {
                $a->setAttribute('target', '_blank');
                $a->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    /** Bọc bảng trong khung cuộn ngang để không vỡ bố cục trên điện thoại. */
    private function wrapTables(DOMDocument $doc, DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//table')) as $table) {
            $wrapper = $doc->createElement('div');
            $wrapper->setAttribute('class', 'table-scroll');
            $wrapper->setAttribute('role', 'region');
            $wrapper->setAttribute('tabindex', '0');
            $wrapper->setAttribute('aria-label', 'Bảng (cuộn ngang để xem đủ)');
            $table->parentNode->replaceChild($wrapper, $table);
            $wrapper->appendChild($table);
        }
    }

    /**
     * Gắn link tới bài liên quan vào lần xuất hiện ĐẦU TIÊN của focus keyword của bài đó,
     * chỉ trong đoạn văn / mục danh sách (không trong tiêu đề, link có sẵn, code).
     *
     * @param  array<int, array{keyword: string, url: string, title: string}>  $targets
     */
    private function insertInternalLinks(DOMDocument $doc, DOMXPath $xpath, array $targets): void
    {
        $inserted = 0;

        foreach ($targets as $target) {
            if ($inserted >= self::MAX_AUTO_LINKS) {
                return;
            }
            $keyword = trim($target['keyword']);
            if (mb_strlen($keyword) < 3) {
                continue;
            }

            // Bỏ qua nếu bài đã có link tới URL này
            if ($xpath->query('//a[@href="'.htmlspecialchars($target['url'], ENT_QUOTES).'"]')->length > 0) {
                continue;
            }

            $textNodes = $xpath->query('//p//text()[not(ancestor::a) and not(ancestor::code)] | //li//text()[not(ancestor::a) and not(ancestor::code)]');
            foreach ($textNodes as $textNode) {
                /** @var DOMText $textNode */
                $value = $textNode->nodeValue ?? '';
                $pos = mb_stripos($value, $keyword);
                if ($pos === false) {
                    continue;
                }

                // Chỉ khớp trọn từ (tránh link giữa một từ dài hơn)
                $before = $pos > 0 ? mb_substr($value, $pos - 1, 1) : ' ';
                $after = mb_substr($value, $pos + mb_strlen($keyword), 1);
                if (preg_match('/[\p{L}\p{N}]/u', $before) || ($after !== '' && preg_match('/[\p{L}\p{N}]/u', $after))) {
                    continue;
                }

                $matched = mb_substr($value, $pos, mb_strlen($keyword));
                $link = $doc->createElement('a');
                $link->setAttribute('href', $target['url']);
                $link->setAttribute('title', $target['title']);
                $link->setAttribute('data-internal-link', 'auto');
                $link->appendChild($doc->createTextNode($matched));

                $parent = $textNode->parentNode;
                $parent->insertBefore($doc->createTextNode(mb_substr($value, 0, $pos)), $textNode);
                $parent->insertBefore($link, $textNode);
                $textNode->nodeValue = mb_substr($value, $pos + mb_strlen($keyword));

                $inserted++;
                break;
            }
        }
    }
}
