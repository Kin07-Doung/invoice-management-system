<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Marks a product workbook to be read as plain rows; ProductController maps and validates them.
 */
class ProductRowsImport implements ToArray
{
    /** @param array<array-key, mixed> $array */
    public function array(array $array): void {}
}
