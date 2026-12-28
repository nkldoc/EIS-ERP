"""Offline SQL regression: execute the PHP-generated read queries on SQLite.

Only MySQL JSON scalar functions are adapted; no configured database is opened.
Run from the repository root with: python tests/medsup-api-inbox-status-roundtrip-test.py
"""
import json
import sqlite3
import subprocess

php = r'''<?php
require 'public/supplies/sp/tor/api/medsupApiInbox.php';
class CaptureDb {
    public $queries = [];
    function prepare($sql) { return new CaptureStmt($this, $sql); }
}
class CaptureStmt {
    private $db, $sql;
    function __construct($db, $sql) {$this->db=$db; $this->sql=$sql;}
    function execute($params) {$this->db->queries[]=[$this->sql,$params];}
    function fetchColumn() {return 0;}
    function fetchAll($style) {return [];}
}
$db=new CaptureDb();
$admin=['email'=>'admin@example.org','name'=>'Admin','is_admin'=>true];
foreach (['1','0','all'] as $filter) {
    medsupApiInboxFetch($db,$admin,'API_LIST',['status_filter'=>$filter]);
}
medsupApiInboxFetch($db,$admin,'API_ROWS',[
    'request_id'=>str_repeat('a',32),'responsible_email'=>'']);
echo json_encode($db->queries);
'''
result = subprocess.run(['php'], input=php, text=True, capture_output=True, check=True)
queries = json.loads(result.stdout)
# Count uses MySQL's multi-column DISTINCT; exercise the actual list/detail SQL.
reads = [(sql, params) for sql, params in queries if not sql.startswith('SELECT COUNT')]
assert len(reads) == 4
db = sqlite3.connect(':memory:')
db.row_factory = sqlite3.Row
db.create_function('JSON_VALID', 1, lambda value: int(valid_json(value)))
db.create_function('JSON_UNQUOTE', 1, lambda value: value)
db.create_function('JSON_EXTRACT', 2, lambda value, path: json.loads(value).get(path[2:]))


def valid_json(value):
    try:
        json.loads(value)
        return True
    except (ValueError, TypeError):
        return False


db.executescript('''
CREATE TABLE sp_erp_confirmation (
    id INTEGER, request_id TEXT, payload TEXT, confirmed_at TEXT, item_index INTEGER);
CREATE TABLE sp_api_incoming_log (
    request_id TEXT, received_at TEXT, username TEXT, status_code INTEGER, method TEXT, uri TEXT);
CREATE TABLE sp_erp_api_import_status (
    request_id TEXT, owner_email TEXT, is_active INTEGER, reason TEXT,
    changed_name TEXT, changed_at TEXT, PRIMARY KEY(request_id,owner_email));
''')
request_id = 'a' * 32
db.execute('INSERT INTO sp_api_incoming_log VALUES (?,?,?,?,?,?)',
           (request_id, '2026-12-29 10:00:00', 'sender', 200, 'POST', '/procure/incoming/irV1'))


def read(index):
    sql, params = reads[index]
    return list(db.execute(sql, params))


for payload in [{}, {'responsible_email': ''}, {'c_user_full_name': 'Display Name'}]:
    db.execute('DELETE FROM sp_erp_confirmation')
    db.execute('DELETE FROM sp_erp_api_import_status')
    db.execute('INSERT INTO sp_erp_confirmation VALUES (?,?,?,?,?)',
               (1, request_id, json.dumps(payload), None, 0))
    assert read(0)[0]['is_active'] == 1
    assert len(read(3)) == 1
    # Persist the same empty owner partition used by the admin status action.
    db.execute('INSERT INTO sp_erp_api_import_status VALUES (?,?,?,?,?,?)',
               (request_id, '', 0, 'Duplicate receipt', 'Admin', '2026-12-29 10:05:00'))
    assert not read(0), 'Cancelled ownerless request must leave the pending filter'
    cancelled = read(1)
    assert len(cancelled) == 1 and cancelled[0]['is_active'] == 0
    assert cancelled[0]['status_reason'] == 'Duplicate receipt'
    assert read(2)[0]['is_active'] == 0
    assert not read(3), 'Cancelled request must not be selectable for import'
    db.execute('UPDATE sp_erp_api_import_status SET is_active=1')
    assert read(0)[0]['is_active'] == 1
    assert not read(1)
    assert len(read(3)) == 1

db.execute('INSERT INTO sp_erp_confirmation VALUES (?,?,?,?,?)',
           (2, request_id, json.dumps({'responsible_email': 'owner@example.org'}), None, 1))
db.execute('UPDATE sp_erp_api_import_status SET is_active=0 WHERE owner_email=?', ('',))
pending = read(0)
assert len(pending) == 1 and pending[0]['responsible_email'] == 'owner@example.org'
assert read(1)[0]['responsible_email'] == ''
assert not read(3), 'Another owner remaining active must not reopen the cancelled partition'
print('PASS: ownerless legacy cancellation, reason, filters, import guard, restore and owner isolation')
