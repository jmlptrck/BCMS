<?php

namespace App\Services;

class OfficialBookSpreadsheet
{
    /** @param list<array<string, mixed>> $entries
     * @param  array<string, mixed>  $filters
     */
    public function contents(array $entries, array $filters): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bcms-book-');
        if ($path === false) {
            throw new \RuntimeException('Cannot create spreadsheet temporary file.');
        }
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Cannot open spreadsheet archive.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Official Book of Cases" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $columns = array_merge(...array_values(OfficialBookOfCases::GROUPS));
            $groups = [];
            foreach (OfficialBookOfCases::GROUPS as $label => $fields) {
                array_push($groups, $label, ...array_fill(0, count($fields) - 1, ''));
            }
            $rows = [['LUPONG TAGAPAMAYAPA OFFICIAL BOOK OF CASES — Barangay Colorado'], ['Reporting filters: '.json_encode(array_filter(array_diff_key($filters, ['section' => true])), JSON_UNESCAPED_UNICODE).' | Cases: '.count($entries)], $groups, array_values($columns)];
            foreach ($entries as $entry) {
                $rows[] = array_map(fn (string $key): string => (string) ($entry[$key] ?? ''), array_keys($columns));
            }
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="2"><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0" borderId="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf><xf fontId="1" borderId="1" applyAlignment="1"><alignment wrapText="1" vertical="center" horizontal="center"/></xf></cellXfs></styleSheet>');
            $zip->addFromString('[Content_Types].xml', str_replace('</Types>', '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>', $zip->getFromName('[Content_Types].xml')));
            $zip->addFromString('xl/_rels/workbook.xml.rels', str_replace('</Relationships>', '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>', $zip->getFromName('xl/_rels/workbook.xml.rels')));
            $zip->addFromString('xl/workbook.xml', str_replace('</workbook>', '<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\'Official Book of Cases\'!$1:$4</definedName></definedNames></workbook>', $zip->getFromName('xl/workbook.xml')));
            $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="26" width="24" customWidth="1"/></cols><sheetData>';
            foreach ($rows as $index => $values) {
                $xml .= '<row r="'.($index + 1).'"'.($index < 4 ? ' ht="42" customHeight="1"' : '').'>';
                foreach ($values as $value) {
                    $safe = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '';
                    $xml .= '<c t="inlineStr" s="'.($index < 4 ? '1' : '0').'"><is><t xml:space="preserve">'.htmlspecialchars($safe, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
                }
                $xml .= '</row>';
            }
            $xml .= '</sheetData><mergeCells count="5"><mergeCell ref="A1:Z1"/><mergeCell ref="A2:Z2"/><mergeCell ref="A3:I3"/><mergeCell ref="J3:S3"/><mergeCell ref="T3:Z3"/></mergeCells><pageSetup orientation="landscape" paperSize="8"/><headerFooter><oddFooter>&amp;RPage &amp;P of &amp;N</oddFooter></headerFooter></worksheet>';
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
            $zip->close();
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new \RuntimeException('Cannot read spreadsheet.');
            }

            return $contents;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
