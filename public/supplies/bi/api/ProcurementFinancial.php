<?php
// Read-only financial data for the three executive reports. One contract per PR array.
function procurementFinancialEnrich($rows, $fetch) {
    $indexes=array(); $contracts=array();
    foreach($rows as $i=>$row){$indexes[intval($row['tor_id'])]=$i;$rows[$i]['financial_contracts']=array();}
    foreach(array_chunk(array_keys($indexes),400) as $ids){
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $items=$fetch("SELECT c.sp_tor_contract_id,c.sp_tor_id,c.c_code,c.f_total_amt,
            CONVERT(VARCHAR(10),c.d_doc_date,120) AS contract_date,
            s.i_type_contract,s.i_purchase,
            ISNULL((SELECT TOP 1 e.c_name FROM NMU_EIS.dbo.bg_expense e WHERE e.bg_expense_id=s.po_expense_id),N'ไม่ระบุหมวดรายจ่าย') AS expense_name
            FROM dbo.sp_tor_contract c INNER JOIN dbo.sp_tor s ON s.tor_id=c.sp_tor_id
            WHERE c.i_enabled=1 AND ISNULL(c.i_notor,0)=0 AND c.sp_tor_id IN ($marks)
            ORDER BY c.sp_tor_contract_id",$ids);
        foreach($items as $c){
            $c['f_total_amt']=floatval($c['f_total_amt']);$c['periods']=array();
            $contracts[intval($c['sp_tor_contract_id'])]=$c;
        }
        // Aggregate detail amounts separately from checks: joins must not multiply money.
        $periods=$fetch("SELECT c.sp_tor_contract_id,p.sp_tor_hdr_period_id,p.i_period,
            CONVERT(VARCHAR(10),p.d_period_date,120) AS due_date,
            ISNULL(a.amount,0) AS amount,ISNULL(pay.paid_amount,0) AS paid_amount
            FROM dbo.sp_tor_contract c INNER JOIN dbo.sp_tor_hdr_period p
                ON p.sp_tor_contract_id=c.sp_tor_contract_id AND p.i_enabled=1
            OUTER APPLY(SELECT SUM(ISNULL(d.f_net_total_price,0)) AS amount
                FROM dbo.sp_tor_dtl_period d WHERE d.sp_tor_hdr_period_id=p.sp_tor_hdr_period_id AND d.i_enabled=1) a
            OUTER APPLY(SELECT SUM(ISNULL(d.f_net_total_price,0)) AS paid_amount
                FROM dbo.sp_check_period_hdr h INNER JOIN dbo.sp_check_period_dtl d ON d.sp_check_period_hdr_id=h.sp_check_period_hdr_id
                WHERE h.sp_tor_hdr_period_id=p.sp_tor_hdr_period_id AND h.i_enabled=1
                AND EXISTS(SELECT 1 FROM NMU_EIS.dbo.po_working_hdr w
                    WHERE w.po_working_hdr_id=h.po_working_hdr_id AND w.i_enable=1 AND ISNULL(w.i_status_last,0)>=11)) pay
            WHERE c.i_enabled=1 AND ISNULL(c.i_notor,0)=0 AND c.sp_tor_id IN ($marks)
            ORDER BY c.sp_tor_contract_id,p.i_period,p.sp_tor_hdr_period_id",$ids);
        foreach($periods as $p){
            $id=intval($p['sp_tor_contract_id']);
            if(!isset($contracts[$id]))continue;
            $p['amount']=floatval($p['amount']);$p['paid_amount']=floatval($p['paid_amount']);
            $contracts[$id]['periods'][]=$p;
        }
    }
    foreach($contracts as $c){
        $id=intval($c['sp_tor_id']);
        if(isset($indexes[$id]))$rows[$indexes[$id]]['financial_contracts'][]=$c;
    }
    return $rows;
}
