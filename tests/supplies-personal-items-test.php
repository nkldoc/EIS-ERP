<?php
// Pure service tests; no configuration, SQL Server connection or live writes.
require __DIR__.'/../public/supplies/api/userMenu/personalItemsService.php';
function expect($ok,$message) { if (!$ok) throw new RuntimeException($message); }
function rejects($callback,$class) {
    try { $callback(); } catch (Throwable $error) { expect($error instanceof $class,'Unexpected exception: '.get_class($error)); return; }
    throw new RuntimeException('Expected rejection');
}
$calls=array(); $responses=array();
$query=function($sql,$params)use(&$calls,&$responses) { $calls[]=array($sql,$params); return array_shift($responses) ?? array(); };
$call=function($mode,$input)use($query) { return suppliesPersonalItems($mode,$input,7,false,'valid-token',$query); };
$note=array('csrf_token'=>'valid-token','title'=>'ทดสอบบันทึก','note_date'=>'2026-12-09','body'=>'รายละเอียดส่วนตัว','user_id'=>99);
$responses=array(array(array('note_id'=>12)));
expect($call('note_save',$note)['note_id']===12,'Create returns new ID');
expect($calls[0][1][0]===7,'Owner comes from session, ignores posted owner');
$calls=array();$responses=array(array(array('note_id'=>12)));
$call('note_save',$note+array('note_id'=>12));
expect(strpos($calls[0][0],'WHERE note_id=? AND user_id=?')!==false,'Update requires owner');
expect(array_slice($calls[0][1],-2)===array(12,7),'Update binds owner');
$responses=array(array());
rejects(function()use($call,$note){$call('note_save',$note+array('note_id'=>999));},OutOfBoundsException::class);
$calls=array();$responses=array(array());
rejects(function()use($call){$call('note_get',array('note_id'=>999,'user_id'=>99));},OutOfBoundsException::class);
expect($calls[0][1]===array(999,7),'Other users cannot read notes');
$calls=array();$responses=array(array(),array());
$state=$call('state',array('parent_id'=>3));
expect($state['csrf_token']==='valid-token','State provides token');
expect($calls[0][1]===array(7),'List notes for owner only');
expect($calls[1][1]===array(7,3,7),'Favorites scoped to owner, system and permission');
$calls=array();
rejects(function()use($call,$note){$call('note_save',array_merge($note,array('csrf_token'=>'wrong')));},DomainException::class);
expect(!$calls,'CSRF rejection before querying');
rejects(function()use($call,$note){$call('note_save',array_merge($note,array('note_date'=>'2026-02-30')));},InvalidArgumentException::class);
rejects(function()use($call,$note){$call('note_save',array_merge($note,array('title'=>'')));},InvalidArgumentException::class);
$calls=array();$responses=array(array());
$favorite=array('csrf_token'=>'valid-token','menu_id'=>'sp-checking?st=ST0013','parent_id'=>3,'checked'=>'1');
rejects(function()use($call,$favorite){$call('favorite_save',$favorite);},DomainException::class);
expect(count($calls)===1,'Unpermitted menu is never saved');
$calls=array();$responses=array(array(array('dc_menu_id'=>5)),array());
$call('favorite_save',$favorite);
expect($calls[0][1]===array('sp-checking?st=ST0013',7),'Check session user permission');
expect($calls[1][1]===array(7,3,'sp-checking?st=ST0013',7,3,'sp-checking?st=ST0013'),'Save favorite for session user');
$calls=array();$responses=array(array());
$call('favorite_save',array_merge($favorite,array('checked'=>'0')));
expect($calls[0][1]===array(7,3,'sp-checking?st=ST0013'),'Removal only affects owner');
$calls=array();$responses=array(array(array('note_id'=>12)));
expect($call('note_delete',array('note_id'=>12,'user_id'=>99,'csrf_token'=>'valid-token'))['note_id']===12,'Delete returns ID');
expect(strpos($calls[0][0],'DELETE FROM dbo.supplies_user_note OUTPUT deleted.note_id WHERE note_id=? AND user_id=?')!==false,'Delete requires owner');
expect($calls[0][1]===array(12,7),'Delete binds session owner');
$responses=array(array());
rejects(function()use($call){$call('note_delete',array('note_id'=>999,'csrf_token'=>'valid-token'));},OutOfBoundsException::class);
$calls=array();
rejects(function()use($call){$call('note_delete',array('note_id'=>12,'csrf_token'=>'wrong'));},DomainException::class);
expect(!$calls,'Delete CSRF rejection before SQL');
$png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
$imageBody="EIS-NOTE-IMAGES/1\n".json_encode(array('text'=>'Caption','images'=>array($png)));
$calls=array();$responses=array(array(array('note_id'=>12)));
$call('note_save',array_merge($note,array('body'=>$imageBody)));
expect($calls[0][1][3]===$imageBody,'Image and text stored together');
$captionBody="EIS-NOTE-IMAGES/1\n".json_encode(array('text'=>'Text','images'=>array(array('src'=>$png,'caption'=>"Image description\nsecond line"))));
$calls=array();$responses=array(array(array('note_id'=>12)));
$call('note_save',array_merge($note,array('body'=>$captionBody)));
expect($calls[0][1][3]===$captionBody,'Per-image captions stored with image');
$badCaptionBody="EIS-NOTE-IMAGES/1\n".json_encode(array('text'=>'Text','images'=>array(array('src'=>$png,'caption'=>str_repeat('x',2001)))));
rejects(function()use($call,$note,$badCaptionBody){$call('note_save',array_merge($note,array('body'=>$badCaptionBody)));},InvalidArgumentException::class);
foreach (array('data:image/svg+xml;base64,PHN2Zz4=', 'data:image/png;base64,aGVsbG8=', 'https://example.com/image.png') as $invalidImage) {
    $calls=array();
    $badBody="EIS-NOTE-IMAGES/1\n".json_encode(array('text'=>'Caption','images'=>array($invalidImage)));
    rejects(function()use($call,$note,$badBody){$call('note_save',array_merge($note,array('body'=>$badBody)));},InvalidArgumentException::class);
    expect(!$calls,'Invalid images rejected before SQL');
}
echo "PASS: user isolation, note CRUD, validation, CSRF and menu permissions\n";
