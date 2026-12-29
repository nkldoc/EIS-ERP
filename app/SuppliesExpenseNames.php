<?php

/** Display annual expense names without changing legacy lookup IDs or eligibility. */
final class SuppliesExpenseNames
{
    private static $names = array();

    public static function year(array $request, $default = null)
    {
        foreach (array('expense_name_year', 'i_year', 'i_yyyy', 'i_budget_year', 'bg_year') as $key) {
            $year = self::normalizeYear($request[$key] ?? null);
            if ($year !== null) return $year;
        }
        $year = self::normalizeYear($default);
        if ($year !== null) return $year;
        return (int)date('Y') + ((int)date('n') >= 10 ? 1 : 0);
    }

    private static function normalizeYear($value)
    {
        if (!is_scalar($value) || !preg_match('/^\d{4}$/', (string)$value)) return null;
        $year = (int)$value;
        if ($year >= 2400) $year -= 543;
        return $year >= 1900 && $year <= 2200 ? $year : null;
    }

    public static function row($db, array $row, array $request)
    {
        if (!isset($row['c_code']) || !array_key_exists('c_name', $row)) return $row;
        $year = self::year($request, defined('YEARBG') ? YEARBG : null);
        $key = spl_object_hash($db) . ':' . $year;
        if (!isset(self::$names[$key])) {
            self::$names[$key] = array();
            // Read all annual names once per lookup request, not once per list row.
            // Matching by code also supports legacy po_expense / NMU IDs.
            $stmt = $db->QueryParam(
                'SELECT a.c_code, ISNULL(b.c_name, a.c_name) AS c_name
                 FROM NMU_EIS.dbo.bg_expense a
                 LEFT JOIN NMU_EIS.dbo.bg_down_temp_dc_expense b
                   ON b.bg_expense_id=a.bg_expense_id AND b.i_step=4 AND b.i_year=?
                 ORDER BY a.i_enable DESC, a.i_last DESC, a.bg_expense_id DESC, b.c_name',
                array($year)
            );
            if ($stmt === false) {
                error_log('Supplies annual expense names lookup failed for year ' . $year);
            } else {
                while ($annual = $db->Fetch($stmt)) {
                    $code = trim((string)$annual['c_code']);
                    if ($annual['c_name'] !== null && !array_key_exists($code, self::$names[$key])) {
                        self::$names[$key][$code] = $annual['c_name'];
                    }
                }
                $db->FreeSTMT($stmt);
            }
        }
        $code = trim((string)$row['c_code']);
        if (array_key_exists($code, self::$names[$key])) $row['c_name'] = self::$names[$key][$code];
        return $row;
    }
}
