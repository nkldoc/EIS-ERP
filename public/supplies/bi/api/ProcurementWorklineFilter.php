<?php
// The empty selection means all worklines; zero explicitly means unassigned.
function procurementWorklineCondition($alias,&$params,$request=null) {
    $request=$request===null?$_REQUEST:$request;
    $value=$request['workline_id']??'';
    if($value==='')return '';
    if(!is_scalar($value)||filter_var($value,FILTER_VALIDATE_INT)===false||intval($value)<0)throw new InvalidArgumentException('Invalid workline');
    $params[]=intval($value);
    return " AND ISNULL($alias.dc_department_id,0)=?";
}
