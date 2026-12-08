<?php
// Batch item names for title/item searches; retain one row per PR.
function procurementYearlyItemsEnrich($rows,$fetch) {
    $indexes=array();$names=array();
    foreach($rows as $i=>$row){$id=intval($row['tor_id']);$indexes[$id]=$i;$rows[$i]['item_names']=array();}
    foreach(array_chunk(array_keys($indexes),400) as $ids){
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $items=$fetch("SELECT DISTINCT sp_tor_id,c_name FROM dbo.sp_tor_dtl WHERE sp_tor_id IN ($marks) AND NULLIF(LTRIM(RTRIM(c_name)),'') IS NOT NULL ORDER BY sp_tor_id,c_name",$ids);
        foreach($items as $item){$id=intval($item['sp_tor_id']);$name=trim((string)$item['c_name']);if(isset($indexes[$id])&&$name!=='')$names[$id][$name]=true;}
    }
    foreach($names as $id=>$items)$rows[$indexes[$id]]['item_names']=array_map('strval',array_keys($items));
    return $rows;
}
