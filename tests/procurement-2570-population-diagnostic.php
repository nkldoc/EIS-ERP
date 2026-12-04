<?php
// SELECT-only exploration; does not change application queries or data.
$_SERVER['SERVER_NAME']='localhost';
ob_start(); require 'C:/xampp/htdocs/api-nmu/conf/config.php'; ob_end_clean();
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR,"Connection unavailable\n"); exit(1); }
function diagnosticSelect($sql) {
    global $conn;
    $stmt=@sqlsrv_query($conn,$sql,array(),array('QueryTimeout'=>30));
    if (!$stmt) { foreach(sqlsrv_errors() ?: array() as $e) fwrite(STDERR,$e['message']."\n"); exit(1); }
    $rows=array(); while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
    echo json_encode($rows,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
}
diagnosticSelect("SELECT s.i_type_bg,b.c_name AS type_name,s.i_is_notor,s.i_parent,
 CASE WHEN ISNULL(s.parent_id,0)>0 THEN 1 ELSE 0 END AS has_parent,COUNT(*) AS total,
 SUM(CASE WHEN NULLIF(LTRIM(RTRIM(s.c_code)),'') IS NOT NULL THEN 1 ELSE 0 END) AS with_pr_code
 FROM dbo.sp_tor s LEFT JOIN dbo.sp_type_bg b ON b.sp_type_bg_id=s.i_type_bg
 WHERE s.i_enabled=1 AND s.i_yyyy=2027
 GROUP BY s.i_type_bg,b.c_name,s.i_is_notor,s.i_parent,CASE WHEN ISNULL(s.parent_id,0)>0 THEN 1 ELSE 0 END
 ORDER BY s.i_type_bg,s.i_is_notor,s.i_parent");
diagnosticSelect("SELECT TABLE_NAME,COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
 WHERE TABLE_NAME IN ('sp_tor_hdr_period','sp_tor_contract') AND
 (COLUMN_NAME LIKE '%parent%' OR COLUMN_NAME LIKE '%period%' OR COLUMN_NAME LIKE '%split%' OR COLUMN_NAME LIKE '%year%' OR COLUMN_NAME LIKE '%enable%' OR COLUMN_NAME LIKE '%tor%' OR COLUMN_NAME LIKE '%yyyy%') ORDER BY TABLE_NAME,ORDINAL_POSITION");
diagnosticSelect("SELECT COUNT(*) AS active_stored_year,
 SUM(CASE WHEN i_type_bg NOT IN(2,3,12) THEN 1 ELSE 0 END) AS exclude_continuing_prior,
 SUM(CASE WHEN ISNULL(i_type_bg,0) NOT IN(2,3,12) AND ISNULL(i_is_notor,0)=0 THEN 1 ELSE 0 END) AS exclude_continuing_prior_notor,
 SUM(CASE WHEN ISNULL(i_type_bg,0) NOT IN(2,3,12) AND ISNULL(i_is_notor,0)=0 AND ISNULL(i_parent,0)=0 THEN 1 ELSE 0 END) AS exclude_children_too,
 SUM(CASE WHEN i_type_bg=1 THEN 1 ELSE 0 END) AS normal_pr,
 SUM(CASE WHEN i_type_bg IN(1,5,7,11) THEN 1 ELSE 0 END) AS normal_expense_through_inspection,
 SUM(CASE WHEN ISNULL(i_type_bg,0) NOT IN(2,3,12) AND ISNULL(i_is_notor,0)=0 AND c_code LIKE 'PR2569%' THEN 1 ELSE 0 END) AS code_calendar_2569
 FROM dbo.sp_tor WHERE i_enabled=1 AND i_yyyy=2027");
diagnosticSelect("SELECT s.i_type_bg,COUNT(*) AS total,
 SUM(CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4)) + CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END=2570 THEN 1 ELSE 0 END) AS document_fiscal_2570,
 SUM(CASE WHEN s.d_tor_date>='20261001' AND s.d_tor_date<'20271001' THEN 1 ELSE 0 END) AS start_date_fiscal_2570
 FROM dbo.sp_tor s WHERE s.i_enabled=1 AND s.i_yyyy=2027 GROUP BY s.i_type_bg ORDER BY s.i_type_bg");
diagnosticSelect("SELECT s.tor_id,s.c_code,s.i_type_bg,s.i_parent,parent.c_code AS parent_code,parent.i_yyyy AS parent_year,parent.i_type_bg AS parent_type
 FROM dbo.sp_tor s LEFT JOIN dbo.sp_tor parent ON parent.tor_id=TRY_CONVERT(INT,s.i_parent)
 WHERE s.i_enabled=1 AND s.i_yyyy=2027 AND (ISNULL(s.i_parent,0)<>0 OR ISNULL(s.i_type_bg,0) IN(0,4,5,7,11)) ORDER BY s.i_type_bg,s.tor_id");
diagnosticSelect("SELECT c.i_notor,COUNT(*) AS contracts,COUNT(DISTINCT c.sp_tor_id) AS pr_count,
 SUM(CASE WHEN s.tor_id IS NULL THEN 1 ELSE 0 END) AS orphan_contracts
 FROM dbo.sp_tor_contract c LEFT JOIN dbo.sp_tor s ON s.tor_id=c.sp_tor_id
 WHERE c.i_enabled=1 AND c.i_yyyy=2027 GROUP BY c.i_notor");
diagnosticSelect("SELECT COUNT(*) AS physical_period_rows,COUNT(DISTINCT c.sp_tor_id) AS prs_with_periods,
 COUNT(DISTINCT CONCAT(c.sp_tor_contract_id,':',COALESCE(CONVERT(VARCHAR(50),p.i_period),CONCAT('id',p.sp_tor_hdr_period_id)))) AS contract_period_groups,
 COUNT(DISTINCT CONCAT(c.sp_tor_id,':',COALESCE(CONVERT(VARCHAR(50),p.i_period),CONCAT('id',p.sp_tor_hdr_period_id)))) AS pr_period_groups
 FROM dbo.sp_tor s JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id AND c.i_enabled=1 JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id
 WHERE s.i_enabled=1 AND s.i_yyyy=2027");
diagnosticSelect("WITH eligible AS (SELECT s.*,
 TRY_CONVERT(INT,SUBSTRING(c_code,3,4))+CASE WHEN TRY_CONVERT(INT,SUBSTRING(c_code,7,2))>=10 THEN 1 ELSE 0 END AS document_fy
 FROM dbo.sp_tor s WHERE s.i_enabled=1 AND s.i_yyyy=2027 AND ISNULL(s.i_type_bg,0) NOT IN(2,3,12) AND ISNULL(s.i_is_notor,0)=0)
 SELECT i_type_bg,COUNT(*) AS total,SUM(CASE WHEN ISNULL(sp_emp_id,0)>0 THEN 1 ELSE 0 END) AS assigned
 FROM eligible WHERE document_fy=2570 AND TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) BETWEEN 1 AND 12 GROUP BY i_type_bg ORDER BY i_type_bg");
diagnosticSelect("SELECT s.tor_id,s.c_code,s.i_type_bg,s.i_parent,s.c_name,CONVERT(VARCHAR(10),s.d_tor_date,120) AS start_date,
 parent.c_code AS parent_code,parent.i_type_bg AS parent_type
 FROM dbo.sp_tor s LEFT JOIN dbo.sp_tor parent ON parent.tor_id=TRY_CONVERT(INT,s.i_parent)
 WHERE s.i_enabled=1 AND s.i_yyyy=2027 AND ISNULL(s.i_type_bg,0) NOT IN(2,3,12) AND ISNULL(s.i_is_notor,0)=0
 AND (TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4))+CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END<>2570
 OR TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) NOT BETWEEN 1 AND 12) ORDER BY s.tor_id");
diagnosticSelect("SELECT TOP 8 c.sp_tor_id,c.sp_tor_contract_id,c.c_code,p.i_period,COUNT(*) AS physical_rows,
 MIN(p.i_period_contract) AS min_period_contract,MAX(p.i_period_contract) AS max_period_contract,
 MIN(p.i_enabled) AS min_enabled,MAX(p.i_enabled) AS max_enabled
 FROM dbo.sp_tor s JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id AND c.i_enabled=1
 JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id
 WHERE s.i_enabled=1 AND s.i_yyyy=2027 GROUP BY c.sp_tor_id,c.sp_tor_contract_id,c.c_code,p.i_period HAVING COUNT(*)>1 ORDER BY COUNT(*) DESC");
diagnosticSelect("SELECT c.i_notor,COUNT(*) AS contracts,COUNT(DISTINCT c.sp_tor_id) AS linked_prs,
 SUM(CASE WHEN ISNULL(s.i_is_notor,0)>0 THEN 1 ELSE 0 END) AS linked_no_tor
 FROM dbo.sp_tor_contract c JOIN dbo.sp_tor s ON s.tor_id=c.sp_tor_id WHERE c.i_enabled=1 AND s.i_enabled=1 AND s.i_yyyy=2027 GROUP BY c.i_notor");
diagnosticSelect("WITH eligible AS (SELECT s.* FROM dbo.sp_tor s WHERE s.i_enabled=1 AND s.i_yyyy=2027
 AND ISNULL(s.i_type_bg,0) NOT IN(2,3,12) AND ISNULL(s.i_is_notor,0)=0
 AND TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) BETWEEN 1 AND 12
 AND TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4))+CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END=2570)
 SELECT COUNT(*) AS matching_412,SUM(CASE WHEN ISNULL(i_parent,0)=0 THEN 1 ELSE 0 END) AS exclude_all_continuing_children_411 FROM eligible");
diagnosticSelect("SELECT s.tor_id,s.c_code,s.i_type_bg,s.i_parent,parent.c_code AS parent_code,parent.i_type_bg AS parent_type,s.c_name
 FROM dbo.sp_tor s JOIN dbo.sp_tor parent ON parent.tor_id=TRY_CONVERT(INT,s.i_parent) WHERE s.tor_id=5558");
diagnosticSelect("SELECT COUNT(*) AS active_period_rows,
 COUNT(DISTINCT CONCAT(c.sp_tor_contract_id,':',COALESCE(CONVERT(VARCHAR(50),p.i_period),CONCAT('id',p.sp_tor_hdr_period_id)))) AS active_contract_period_groups,
 COUNT(DISTINCT s.tor_id) AS distinct_prs
 FROM dbo.sp_tor s JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id AND c.i_enabled=1
 JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id AND p.i_enabled=1
 WHERE s.i_enabled=1 AND s.i_yyyy=2027");
