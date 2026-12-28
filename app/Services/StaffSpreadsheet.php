<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class StaffSpreadsheet
{
    public function read(string $path): array
    {
        if (! is_file($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('Provide an existing XLSX staff contact list.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the spreadsheet.');
        }
        try {
            $strings = [];
            $shared = $zip->getFromName('xl/sharedStrings.xml');
            if ($shared !== false) {
                $xml = $this->xml($shared);
                foreach ($xml->xpath('//*[local-name()="si"]') as $item) {
                    $strings[] = implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]')));
                }
            }
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheet === false) {
                throw new RuntimeException('The first worksheet is missing.');
            }
            $xml = $this->xml($sheet);
            $rows = [];
            foreach ($xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
                $values = [];
                foreach ($row->xpath('./*[local-name()="c"]') as $cell) {
                    preg_match('/^([A-Z]+)/', (string) $cell['r'], $match);
                    $column = 0;
                    foreach (str_split($match[1] ?? 'A') as $letter) {
                        $column = $column * 26 + ord($letter) - 64;
                    }
                    $type = (string) $cell['t'];
                    $raw = $cell->xpath('./*[local-name()="v"]');
                    $value = (string) ($raw[0] ?? '');
                    if ($type === 's') {
                        $value = $strings[(int) $value] ?? '';
                    }
                    if ($type === 'inlineStr') {
                        $value = implode('', array_map('strval', $cell->xpath('.//*[local-name()="t"]')));
                    }
                    $values[$column - 1] = $value;
                }
                $filled = array_fill(0, max(7, $values ? max(array_keys($values)) + 1 : 7), '');
                foreach ($values as $key => $value) {
                    $filled[$key] = $value;
                }
                $rows[] = $filled;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function xml(string $source): \SimpleXMLElement
    {
        if (strlen($source) > 20 * 1024 * 1024) {
            throw new RuntimeException('Spreadsheet XML is too large.');
        }
        $xml = simplexml_load_string($source, \SimpleXMLElement::class, LIBXML_NONET);
        if (! $xml) {
            throw new RuntimeException('Invalid spreadsheet XML.');
        }

        return $xml;
    }
}
