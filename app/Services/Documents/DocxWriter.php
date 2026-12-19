<?php
declare(strict_types=1);

namespace App\Services\Documents;

/**
 * Minimal DOCX writer (Office Open XML) using ZipArchive.
 * Full Unicode support, including Arabic / RTL text.
 */
final class DocxWriter
{
    /** @var array<int,array{text:string,style?:string,bold?:bool,size?:int,bullet?:bool,align?:?string}> */
    private array $blocks = [];
    private string $title;
    private bool $rtl = false;

    public function __construct(string $title = 'Resume')
    {
        $this->title = $title;
    }

    public function setRtl(bool $rtl): void
    {
        $this->rtl = $rtl;
    }

    public function add(string $text, string $style = 'Normal', bool $bold = false, ?int $size = null, ?string $align = null): void
    {
        $this->blocks[] = ['text' => $text, 'style' => $style, 'bold' => $bold, 'size' => $size, 'align' => $align];
    }

    public function bullet(string $text): void
    {
        $this->blocks[] = ['text' => $text, 'style' => 'ListBullet', 'bullet' => true];
    }

    public function build(): string
    {
        $body = '';
        foreach ($this->blocks as $block) {
            $body .= $this->paragraph($block);
        }
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
            . '</w:body></w:document>';

        $zip = new \ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create DOCX archive');
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rels());
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/_rels/document.xml.rels', $this->documentRels());
        $zip->addFromString('word/styles.xml', $this->styles());
        $zip->addFromString('word/numbering.xml', $this->numbering());
        $zip->addFromString('docProps/core.xml', $this->coreProps());
        $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>AI Job Hunter</Application></Properties>');
        $zip->close();
        $data = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }

    private function paragraph(array $block): string
    {
        $text = (string) $block['text'];
        $style = (string) ($block['style'] ?? 'Normal');
        $bold = !empty($block['bold']);
        $size = isset($block['size']) ? (int) $block['size'] : null;
        $align = (string) ($block['align'] ?? ($this->rtl ? 'right' : 'left'));
        $bullet = !empty($block['bullet']);

        $paragraphProps = '<w:pPr>';
        if ($style !== 'Normal') {
            $paragraphProps .= '<w:pStyle w:val="' . $this->esc($style) . '"/>';
        }
        if ($bullet) {
            $paragraphProps .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>';
        }
        if ($align !== 'left') {
            $paragraphProps .= '<w:jc w:val="' . $this->esc($align) . '"/>';
        }
        if ($this->rtl) {
            $paragraphProps .= '<w:bidi/>';
        }
        $paragraphProps .= '</w:pPr>';

        $runProps = '<w:rPr>';
        if ($bold) {
            $runProps .= '<w:b/><w:bCs/>';
        }
        if ($this->rtl) {
            $runProps .= '<w:rtl/>';
        }
        if ($size !== null) {
            $runProps .= '<w:sz w:val="' . ($size * 2) . '"/><w:szCs w:val="' . ($size * 2) . '"/>';
        }
        $runProps .= '</w:rPr>';

        $lines = preg_split('/\n/', $text) ?: [''];
        $runs = '';
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $runs .= '<w:r><w:br/></w:r>';
            }
            $runs .= '<w:r>' . $runProps . '<w:t xml:space="preserve">' . $this->esc($line) . '</w:t></w:r>';
        }
        return '<w:p>' . $paragraphProps . $runs . '</w:p>';
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function rels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function documentRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/>'
            . '</Relationships>';
    }

    private function numbering(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:abstractNum w:abstractNumId="0">'
            . '<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/>'
            . '<w:pPr><w:ind w:left="360" w:hanging="360"/></w:pPr>'
            . '<w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:hint="default"/></w:rPr></w:lvl>'
            . '</w:abstractNum>'
            . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num>'
            . '</w:numbering>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Segoe UI"/><w:sz w:val="22"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="80" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="40"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="26"/><w:color w:val="0F4C4C"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="22"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="ListBullet"><w:name w:val="List Bullet"/><w:basedOn w:val="Normal"/><w:pPr><w:ind w:left="360" w:hanging="360"/></w:pPr></w:style>'
            . '</w:styles>';
    }

    private function coreProps(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . $this->esc($this->title) . '</dc:title>'
            . '<dc:creator>AI Job Hunter</dc:creator>'
            . '<cp:lastModifiedBy>AI Job Hunter</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }
}
