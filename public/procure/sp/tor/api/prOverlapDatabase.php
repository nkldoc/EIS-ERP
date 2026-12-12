<?php
require_once __DIR__.'/../../../lib/database/DatabaseServer.php';
// Keep errors inside the dedicated overlap API instead of DatabaseServer's die(print_r(...)).
class PrOverlapDatabase extends DatabaseServer {
    public function QueryParam($sql,$params) {
        $stmt=@sqlsrv_query($this->conn,$sql,$params);
        if ($stmt===false) {
            $codes=array();
            foreach (sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: array() as $error) $codes[]=(int)$error['code'];
            error_log('PR_OVERLAP_SQL codes='.implode(',',$codes));
            throw new RuntimeException('Overlap database query failed');
        }
        return $stmt;
    }
    public function GetDataBySQL($sql,$params) {
        $stmt=$this->QueryParam($sql,$params);
        try {
            $row=$this->Fetch($stmt,SQLSRV_FETCH_BOTH);
            if (!$row) return null;
            return $this->NumFields($stmt)===1 ? $row[0] : $row;
        } finally { $this->FreeSTMT($stmt); }
    }
}
