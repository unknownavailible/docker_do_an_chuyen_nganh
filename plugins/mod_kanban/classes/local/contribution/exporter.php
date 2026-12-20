<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_kanban\local\contribution;

/**
 * Export only the cells authorised by report_table.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exporter {
    /**
     * Escape a value for use in the report.
     *
     * @param mixed $value
     */
    private static function escape($value): string {
        return htmlspecialchars(
            preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', (string)$value),
            ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1,
            'UTF-8'
        );
    }

    /**
     * Write the report sections to an Excel workbook.
     *
     * @param string $path
     * @param array $meta
     * @param array $sections
     */
    public static function xlsx(string $path, array $meta, array $sections): void {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \moodle_exception('cannotcreatefile');
        }
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $zip->addFromString('_rels/.rels', $rels . '<Relationship Id="rId1" Type="' . $rel .
            '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="' . $mime . 'sheet.main+xml"/>';
        $book = '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets>';
        foreach ($sections as $index => $section) {
            $i = $index + 1;
            $file = 'worksheets/sheet' . $i . '.xml';
            $types .= '<Override PartName="/xl/' . $file . '" ContentType="' . $mime . 'worksheet+xml"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Type="' . $rel . '/worksheet" Target="' . $file . '"/>';
            $book .= '<sheet name="' . self::escape(\core_text::substr($section['title'], 0, 31)) .
                '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $lines = array_map(static fn($line) => [$line], $meta);
            $links = !empty($section['rows'][0]['url']);
            $lines[] = array_merge($section['columns'], $links ? ['URL'] : []);
            foreach ($section['rows'] as $row) {
                $lines[] = array_merge($row['cells'], $links ? [$row['url']] : []);
            }
            $xml = '<worksheet xmlns="' . $main . '"><sheetViews><sheetView workbookViewId="0">' .
                '<pane state="frozen" ySplit="' . (count($meta) + 1) . '" activePane="bottomLeft"/></sheetView></sheetViews>' .
                '<cols><col min="1" max="14" width="26" customWidth="1"/></cols><sheetData>';
            foreach ($lines as $n => $line) {
                $xml .= '<row r="' . ($n + 1) . '">';
                foreach ($line as $cell) {
                    // Never interpret user-provided titles or comments as formulas.
                    $xml .= is_int($cell) ? '<c><v>' . $cell . '</v></c>' :
                        '<c t="inlineStr"><is><t xml:space="preserve">' . self::escape($cell) . '</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString('xl/' . $file, $xml . '</sheetData></worksheet>');
        }
        $zip->addFromString('xl/workbook.xml', $book . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels . '</Relationships>');
        $zip->addFromString('[Content_Types].xml', $types . '</Types>');
        if (!$zip->close()) {
            throw new \moodle_exception('cannotcreatefile');
        }
    }

    /**
     * Render one report section as HTML.
     *
     * @param array $meta
     * @param array $section
     */
    public static function html(array $meta, array $section): string {
        $html = '<h2>' . self::escape($section['title']) . '</h2>';
        foreach ($meta as $line) {
            $html .= self::escape($line) . '<br/>';
        }
        $html .= '<table border="1" cellpadding="3"><thead><tr bgcolor="#e3eef7">';
        foreach ($section['columns'] as $label) {
            $html .= '<th>' . self::escape($label) . '</th>';
        }
        $html .= '</tr></thead>';
        foreach ($section['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row['cells'] as $i => $value) {
                $content = self::escape($value);
                if ($i === 2 && !empty($row['url'])) {
                    $content = '<a href="' . self::escape($row['url']) . '">' . $content . '</a>';
                }
                $html .= '<td>' . $content . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    }

    /**
     * Send the requested report to the browser.
     *
     * @param string $format
     * @param int $id
     * @param array $meta
     * @param array $sections
     */
    public static function send(string $format, int $id, array $meta, array $sections): void {
        global $CFG;
        $name = 'kanban-' . $id . '-' . date('Ymd-His');
        if ($format === 'xlsx') {
            require_once($CFG->libdir . '/filelib.php');
            $path = make_request_directory() . '/' . $name . '.xlsx';
            self::xlsx($path, $meta, $sections);
            send_file($path, basename($path), 0, 0, false, true);
            return;
        }
        if ($format !== 'pdf') {
            throw new \invalid_parameter_exception('Invalid report format');
        }
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->SetFont('dejavusans', '', 8);
        foreach ($sections as $section) {
            $pdf->AddPage();
            $pdf->writeHTML(self::html($meta, $section));
        }
        $pdf->Output($name . '.pdf', 'D');
    }
}
