<?php

declare(strict_types=1);

namespace Flag\Good\Model;

class PictureTag
{
    public function __construct(private readonly \Magento\Framework\Escaper $escaper)
    {
    }

    public function attributes(\DOMElement $image): string
    {
        $out = [];
        foreach ($image->attributes as $attribute) {
            $value = $attribute->nodeValue;
            $out[] = $attribute->nodeName . '="' . $this->escaper->escapeHtml($value) . '"';
        }

        return implode(' ', $out);
    }
}
