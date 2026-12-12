<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Callout_Renderer
{
    // phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM extension properties use fixed names.
    public function enhance_alert_blockquote(DOMDocument $document, DOMElement $blockquote): void
    {
        if (strpos(' ' . $blockquote->getAttribute('class') . ' ', ' marklane-callout ') !== false) {
            return;
        }

        $first_paragraph = $this->get_first_child_element($blockquote, 'p');
        if (!$first_paragraph instanceof DOMElement) {
            return;
        }

        $marker = $this->find_alert_marker($first_paragraph);
        if ($marker === null || !$this->is_supported_callout_type($marker['type'])) {
            return;
        }

        $marker['node']->nodeValue = str_replace($marker['original'], '', $marker['node']->nodeValue);
        $this->remove_leading_break($first_paragraph);

        $classes = trim($blockquote->getAttribute('class') . ' marklane-callout marklane-callout-' . $marker['type']);
        $blockquote->setAttribute('class', $classes);
        if ($marker['title'] !== '') {
            $title = $document->createElement('div');
            $title->setAttribute('class', 'marklane-callout__title');
            $title->appendChild($document->createTextNode($marker['title']));
            $blockquote->insertBefore($title, $blockquote->firstChild);
        }

        if (trim($first_paragraph->textContent) === '' && $first_paragraph->getElementsByTagName('*')->length === 0) {
            $blockquote->removeChild($first_paragraph);
        }
    }

    private function get_first_child_element(DOMElement $element, string $tag_name): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === $tag_name) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return array{node: DOMText, type: string, title: string, original: string}|null
     */
    private function find_alert_marker(DOMNode $node): ?array
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                if (preg_match('/^\s*\[!([A-Za-z_-]+)\]([+-])?[ \t]*(.*?)(?:\r?\n|$)/', $child->nodeValue, $matches) === 1) {
                    return array(
                        'node' => $child,
                        'type' => $this->normalize_callout_type((string) $matches[1]),
                        'title' => isset($matches[3]) ? trim((string) $matches[3]) : '',
                        'original' => (string) $matches[0],
                    );
                }

                if (trim($child->nodeValue) !== '') {
                    return null;
                }
            }

            if ($child->hasChildNodes()) {
                $marker = $this->find_alert_marker($child);
                if ($marker !== null) {
                    return $marker;
                }
            }
        }

        return null;
    }

    private function remove_leading_break(DOMElement $paragraph): void
    {
        $node = $paragraph->firstChild;
        while ($node instanceof DOMText && trim($node->nodeValue) === '') {
            $node = $node->nextSibling;
        }

        if ($node instanceof DOMElement && strtolower($node->tagName) === 'br') {
            $paragraph->removeChild($node);
        }
    }
    // phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

    public function normalize_callout_type(string $type): string
    {
        $normalized = strtolower(sanitize_key($type));
        $aliases = array(
            'abstract' => 'note',
            'attention' => 'warning',
            'bug' => 'danger',
            'caution' => 'caution',
            'danger' => 'danger',
            'error' => 'danger',
            'failure' => 'danger',
            'fail' => 'danger',
            'faq' => 'tip',
            'help' => 'tip',
            'hint' => 'tip',
            'info' => 'info',
            'important' => 'important',
            'missing' => 'danger',
            'note' => 'note',
            'question' => 'tip',
            'quote' => 'note',
            'seealso' => 'info',
            'success' => 'tip',
            'summary' => 'note',
            'tip' => 'tip',
            'todo' => 'info',
            'warning' => 'warning',
        );

        return $aliases[$normalized] ?? $normalized;
    }

    public function is_supported_callout_type(string $type): bool
    {
        return in_array($type, array('note', 'tip', 'info', 'important', 'warning', 'caution', 'danger'), true);
    }

}
