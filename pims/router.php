<?php
declare(strict_types=1);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors','0');

/*
 * PIMS local PHP/SQLite API replacement.
 * Runs with PHP's built-in server; no Python or Node.js process is needed.
 * The existing SQLite database is used in place and is never recreated here.
 */
const PIMS_ROOT = __DIR__;
const PIMS_DB = __DIR__ . '/private-data/PIMS_Irrigation_Records.sqlite';

function pims_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO('sqlite:' . PIMS_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    $pdo->exec('PRAGMA busy_timeout=15000');
    return $pdo;
}
function pims_all(string $sql, array $args=[]): array {
    $s=pims_db()->prepare($sql); $s->execute($args); return $s->fetchAll();
}
function pims_one(string $sql, array $args=[]): ?array {
    $s=pims_db()->prepare($sql); $s->execute($args); $r=$s->fetch(); return $r===false?null:$r;
}
function pims_exec(string $sql, array $args=[]): int {
    $s=pims_db()->prepare($sql); $s->execute($args); return $s->rowCount();
}
function pims_scalar(string $sql, array $args=[]): mixed {
    $s=pims_db()->prepare($sql); $s->execute($args); return $s->fetchColumn();
}
function pims_out(mixed $value, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($value, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function pims_body(): array {
    $len=(int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len>2000000) throw new RuntimeException('Request is too large');
    $raw=file_get_contents('php://input');
    if ($raw===false || trim($raw)==='') return [];
    $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($d)) throw new RuntimeException('Invalid JSON request');
    return $d;
}
function pims_id(string $prefix, int $n=12): string {
    return $prefix . strtoupper(substr(bin2hex(random_bytes(16)),0,$n));
}
function pims_now(): string { return date('Y-m-d\TH:i:s'); }
function pims_hidden(string $kind): array {
    return array_map(fn($r)=>$r['record_id'],pims_all('SELECT record_id FROM pims_hidden_records WHERE record_type=?',[$kind]));
}
function pims_clean(string|null $v): string { return trim((string)($v ?? '')); }
function pims_norm(mixed $v): string {
    $s=strtolower(trim((string)($v ?? '')));
    return preg_replace('/\s+/u',' ',$s) ?? $s;
}
function pims_uuid5(string $name): string {
    $ns=hex2bin('6ba7b8119dad11d180b400c04fd430c8');
    $h=sha1($ns.$name,true);
    $h[6]=chr((ord($h[6])&0x0f)|0x50);
    $h[8]=chr((ord($h[8])&0x3f)|0x80);
    return strtoupper(substr(bin2hex($h),0,32));
}
function pims_rebuild_command_areas(string $now, ?string $plotId=null): int {
    $pdo=pims_db();
    $layer='LAYER-DEFAULT-KULAVA-COMMAND';
    if ($plotId) {
        pims_exec("DELETE FROM pims_gis_features WHERE layer_id=? AND gata_record_id=? AND (source_ref LIKE 'PIMS-GATA-COMMAND:%' OR source_ref LIKE 'PIMS-KHASRA-COMMAND:%')",[$layer,$plotId]);
    } else {
        pims_exec("DELETE FROM pims_gis_features WHERE layer_id=? AND (source_ref LIKE 'PIMS-GATA-COMMAND:%' OR source_ref LIKE 'PIMS-KHASRA-COMMAND:%')",[$layer]);
    }
    $sql=<<<'SQL'
SELECT g.id,g.chuki,g.village,g.gata_no,g.khata_numbers,g.area_hectare,
 g.assigned_kulava_id,k.kulava_no,f.id AS geom_id,f.geometry_json,f.properties_json
FROM pims_gata_register g
JOIN kulavas k ON k.kulava_id=g.assigned_kulava_id AND k.chuki=g.chuki
JOIN pims_gis_features f ON f.layer_id='LAYER-DEFAULT-GATA'
 AND (f.gata_record_id=g.id OR (f.chuki=g.chuki AND f.village_name=g.village AND f.gata_no=g.gata_no))
WHERE g.is_confirmed=1 AND g.assigned_kulava_id IS NOT NULL
SQL;
    $args=[];
    if($plotId){$sql.=' AND g.id=?';$args[]=$plotId;}
    $data=pims_all($sql,$args);
    foreach($data as $x){
        $fid='GCOMMAND-'.substr(pims_uuid5($x['id'].'|'.$x['geom_id']),0,18);
        $props=json_decode((string)($x['properties_json']??'{}'),true); if(!is_array($props))$props=[];
        $props=array_merge($props,['command_area_generated'=>true,'assignment_confirmed'=>true,'geometry_source_id'=>$x['geom_id']]);
        pims_exec(<<<'SQL'
INSERT OR IGNORE INTO pims_gis_features
(id,layer_id,feature_name,chuki,geometry_json,created_at,updated_at,kulava_id,kulava_no,
 village_name,gata_record_id,gata_no,khata_no,area_hectare,verification_status,source_ref,properties_json)
VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
SQL,[$fid,$layer,'कुलावा '.$x['kulava_no'].' · '.$x['village'].' · गाटा '.$x['gata_no'],
$x['chuki'],$x['geometry_json'],$now,$now,$x['assigned_kulava_id'],(string)$x['kulava_no'],
$x['village'],$x['id'],$x['gata_no'],$x['khata_numbers'],$x['area_hectare'],
'user_confirmed_assignment','PIMS-GATA-COMMAND:'.$x['id'],json_encode($props,JSON_UNESCAPED_UNICODE)]);
    }
    $ksSql=<<<'SQL'
SELECT p.id,p.chuki,p.village,p.gata_no,p.khata_no,p.area_hectare,p.kulava_id,
 k.kulava_no,f.id AS geom_id,f.geometry_json,f.properties_json
FROM pims_khasra_records p
JOIN kulavas k ON k.kulava_id=p.kulava_id AND k.chuki=p.chuki
JOIN pims_gis_features f ON f.layer_id='LAYER-DEFAULT-GATA'
 AND f.chuki=p.chuki AND f.village_name=p.village
 AND CAST(f.gata_no AS TEXT)=CAST(p.gata_no AS TEXT)
WHERE p.kulava_id IS NOT NULL
SQL;
    $ksArgs=[];
    if($plotId){$ksSql.=' AND p.id=?';$ksArgs[]=$plotId;}
    $ks=pims_all($ksSql,$ksArgs);
    foreach($ks as $x){
        $fid='KCOMMAND-'.substr(pims_uuid5($x['id'].'|'.$x['geom_id']),0,18);
        $props=json_decode((string)($x['properties_json']??'{}'),true);if(!is_array($props))$props=[];
        $props=array_merge($props,['command_area_generated'=>true,'assignment_source'=>'existing_pims_khasra_kulava_link',
            'assignment_confirmed'=>true,'geometry_source_id'=>$x['geom_id'],'khasra_record_id'=>$x['id'],
            'geometry_link'=>'exact_chuki_village_gata']);
        pims_exec(<<<'SQL'
INSERT OR IGNORE INTO pims_gis_features
(id,layer_id,feature_name,chuki,geometry_json,created_at,updated_at,kulava_id,kulava_no,
 village_name,gata_record_id,gata_no,khata_no,area_hectare,verification_status,source_ref,properties_json)
VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
SQL,[$fid,$layer,'कुलावा '.$x['kulava_no'].' · '.$x['village'].' · गाटा '.$x['gata_no'],
$x['chuki'],$x['geometry_json'],$now,$now,$x['kulava_id'],(string)$x['kulava_no'],
$x['village'],$x['id'],$x['gata_no'],$x['khata_no'],$x['area_hectare'],
'existing_khasra_kulava_link_geometry_match','PIMS-KHASRA-COMMAND:'.$x['id'].':'.$x['geom_id'],
json_encode($props,JSON_UNESCAPED_UNICODE)]);
    }
    return count($data)+count($ks);
}

$path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/';
$prefix='/pims';
if($path===$prefix)$path='/'; elseif(str_starts_with($path,$prefix.'/'))$path=substr($path,strlen($prefix));
if (!str_starts_with($path,'/api/')) return false;
require_once __DIR__.'/auth.php';
if(!pims_is_configured()){http_response_code(503);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>'PIMS setup is not complete']);exit;}
if(!pims_is_authenticated()){http_response_code(401);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>'PIMS login required']);exit;}
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if($method==='GET'){
        $qp=[];parse_str((string)(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_QUERY)??''),$qp);
        if($path==='/api/gis/layers'){
            pims_out(pims_all("SELECT l.*,(SELECT COUNT(*) FROM pims_gis_features f WHERE f.layer_id=l.id) AS feature_count FROM pims_gis_layers l ORDER BY l.sort_order,l.name"));
        }
        if($path==='/api/gis/features'){
            $layer=trim((string)($qp['layer_id']??''));$chuki=trim((string)($qp['chuki']??''));$village=trim((string)($qp['village']??''));
            $sql="SELECT f.* FROM pims_gis_features f JOIN pims_gis_layers l ON l.id=f.layer_id WHERE COALESCE(l.visible,1)=1";$args=[];
            if($layer!==''){$sql.=' AND f.layer_id=?';$args[]=$layer;}
            else{$sql.=" AND COALESCE(l.layer_key,'') NOT IN ('GATA_FIELD','GATA_BOUNDARY','DEFAULT-GATA','VILLAGE_BOUNDARY','CHUKI_BOUNDARY')";}
            if($chuki!==''){$sql.=' AND f.chuki=?';$args[]=$chuki;}
            if($village!==''){$sql.=' AND f.village_name=?';$args[]=$village;}
            $sql.=' ORDER BY f.created_at,f.feature_name';pims_out(pims_all($sql,$args));
        }
        if($path==='/api/gis/catalog'){
            pims_out([
              'kulavas'=>pims_all('SELECT kulava_id AS id,chuki,canal,kulava_no,canal_type,bank,pipe_size,mile,furlang,foot FROM kulavas ORDER BY chuki,canal,CAST(kulava_no AS REAL)'),
              'villages'=>pims_all('SELECT village_id AS id,name,chuki,verification_status FROM villages ORDER BY chuki,name'),
              'gatas'=>pims_all('SELECT id,chuki,village,gata_no,khata_no,area_hectare,kulava_id FROM pims_khasra_records ORDER BY village,CAST(gata_no AS REAL),gata_no')
            ]);
        }
        if($path==='/api/gis/gata-command'){
            $page=max(1,(int)($qp['page']??1));$size=max(20,min(100,(int)($qp['page_size']??50)));
            $chuki=trim((string)($qp['chuki']??''));$village=trim((string)($qp['village']??''));$search=strtolower(substr(trim((string)($qp['q']??'')),0,80));
            $where=['1=1'];$args=[];
            if(in_array($chuki,['Mundakheri','Umri'],true)){$where[]='g.chuki=?';$args[]=$chuki;}
            if($village!==''){$where[]='g.village=?';$args[]=$village;}
            if($search!==''){$where[]="(lower(g.gata_no) LIKE ? OR lower(COALESCE(g.khata_numbers,'')) LIKE ? OR lower(g.village) LIKE ? OR lower(COALESCE(g.assigned_kulava_id,'')) LIKE ?)";$pat='%'.$search.'%';array_push($args,$pat,$pat,$pat,$pat);}
            $whereSql=' WHERE '.implode(' AND ',$where);
            $total=(int)pims_scalar('SELECT COUNT(*) FROM pims_gata_register g'.$whereSql,$args);
            $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);$offset=($page-1)*$size;
            $plots=pims_all(<<<SQL
WITH selected AS (
 SELECT g.id,g.chuki,g.village,g.gata_no,g.khata_numbers,g.area_hectare,g.assigned_kulava_id,g.is_confirmed
 FROM pims_gata_register g$whereSql ORDER BY g.chuki,g.village,CAST(g.gata_no AS REAL),g.gata_no LIMIT ? OFFSET ?
), geo AS (
 SELECT f.gata_record_id,COUNT(*) AS geometry_count FROM pims_gis_features f
 JOIN selected s ON s.id=f.gata_record_id WHERE f.layer_id='LAYER-DEFAULT-GATA' GROUP BY f.gata_record_id
)
SELECT selected.*,COALESCE(geo.geometry_count,0) AS geometry_count,k.kulava_no AS assigned_kulava_no,k.canal AS assigned_canal
FROM selected LEFT JOIN geo ON geo.gata_record_id=selected.id
LEFT JOIN kulavas k ON k.kulava_id=selected.assigned_kulava_id
ORDER BY selected.chuki,selected.village,CAST(selected.gata_no AS REAL),selected.gata_no
SQL,array_merge($args,[$size,$offset]));
            $villageWhere=" WHERE v.chuki IN ('Mundakheri','Umri')";$villageArgs=[];
            if(in_array($chuki,['Mundakheri','Umri'],true)){$villageWhere=" WHERE v.chuki=? AND v.chuki IN ('Mundakheri','Umri')";$villageArgs[]=$chuki;}
            $villages=pims_all(<<<SQL
SELECT v.village_id,v.chuki,v.name,COALESCE(g.plot_count,0) AS listed_plot_count,
 COALESCE(g.confirmed_count,0) AS confirmed_plot_count,COALESCE(g.assigned_count,0) AS assigned_plot_count
FROM villages v LEFT JOIN (
 SELECT chuki,village,COUNT(*) AS plot_count,
  SUM(CASE WHEN is_confirmed=1 THEN 1 ELSE 0 END) AS confirmed_count,
  SUM(CASE WHEN assigned_kulava_id IS NOT NULL THEN 1 ELSE 0 END) AS assigned_count
 FROM pims_gata_register GROUP BY chuki,village
) g ON g.chuki=v.chuki AND g.village=v.name$villageWhere
AND v.chuki IN ('Mundakheri','Umri') ORDER BY v.chuki,v.name
SQL,$villageArgs);
            $kulavas=pims_all("SELECT kulava_id AS id,chuki,canal,kulava_no,bank,pipe_size FROM kulavas WHERE kulava_id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='kulavas') ORDER BY chuki,canal,CAST(kulava_no AS REAL)");
            $parcel=pims_all("SELECT chuki,subject_name,title FROM pims_plan_register WHERE record_type='PARCEL_INDEX_STATS' ORDER BY chuki,subject_name");
            $tot=pims_one("SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN assigned_kulava_id IS NOT NULL THEN 1 ELSE 0 END),0) AS assigned,COALESCE(SUM(CASE WHEN is_confirmed=1 THEN 1 ELSE 0 END),0) AS confirmed FROM pims_gata_register g".$whereSql,$args);
            pims_out(['plots'=>$plots,'total_count'=>$total,'page'=>$page,'page_size'=>$size,'total_pages'=>$pages,
              'has_prev'=>$page>1,'has_next'=>$page<$pages,'villages'=>$villages,'kulavas'=>$kulavas,'parcel_index'=>$parcel,
              'stats'=>['plot_numbers_listed'=>(int)$tot['total'],'assigned'=>(int)$tot['assigned'],'confirmed'=>(int)$tot['confirmed'],
                'plot_geometries'=>(int)pims_scalar("SELECT COUNT(DISTINCT gata_record_id) FROM pims_gis_features WHERE layer_id='LAYER-DEFAULT-GATA' AND gata_record_id IS NOT NULL"),
                'geometry_fragments'=>(int)pims_scalar("SELECT COUNT(*) FROM pims_gis_features WHERE layer_id='LAYER-DEFAULT-GATA'"),
                'command_area_features'=>(int)pims_scalar("SELECT COUNT(*) FROM pims_gis_features WHERE layer_id='LAYER-DEFAULT-KULAVA-COMMAND'")]]);
        }
        if($path==='/api/gis/plans'){
            pims_out(pims_all("SELECT * FROM pims_plan_register WHERE chuki IN ('Mundakheri','Umri') ORDER BY chuki,plan_group,subject_name,record_type"));
        }
        $mapQueries=[
          '/api/map/points'=>"SELECT * FROM pims_map_points ORDER BY created_at,title",
          '/api/map/routes'=>"SELECT * FROM pims_map_routes ORDER BY canal_name,route_name",
          '/api/map/kulava-routes'=>"SELECT * FROM pims_map_kulava_routes ORDER BY canal_name,CAST(kulava_no AS TEXT)",
          '/api/map/fields'=>"SELECT * FROM pims_map_fields ORDER BY chuki,village,gata_no"
        ];
        if(isset($mapQueries[$path]))pims_out(pims_all($mapQueries[$path]));
        if($path==='/api/bootstrap'){
            $d=[
              'chukis'=>pims_all('SELECT chuki_id AS id,name FROM chukis ORDER BY name'),
              'canals'=>pims_all('SELECT canal_id AS id,name,canal_type,head_point,bank,mother_canal,district,designed_discharge_cusec,actual_discharge_cusec,cca_hectare,ppa_hectare,length_km FROM canals ORDER BY name'),
              'canal_chuki_map'=>pims_all(<<<'SQL'
SELECT DISTINCT x.chuki,COALESCE(m.canal_id,'') AS canal_id,x.canal AS canal_name,
 COALESCE(m.canal_type,x.canal_type,'???') AS canal_type
FROM (SELECT chuki,canal,canal_type FROM irrigation_records WHERE chuki IS NOT NULL AND canal IS NOT NULL
 UNION SELECT chuki,canal,canal_type FROM kulavas WHERE chuki IS NOT NULL AND canal IS NOT NULL) x
LEFT JOIN canals m ON replace(lower(trim(m.name)),' ','')=replace(lower(trim(x.canal)),' ','')
ORDER BY x.chuki,x.canal
SQL),
              'kulavas'=>pims_all("SELECT kulava_id AS id,chuki,canal,kulava_no,canal_type,bank,pipe_size,mile,furlang,foot,CASE WHEN mile IS NULL AND furlang IS NULL AND foot IS NULL THEN NULL ELSE ROUND(COALESCE(mile,0)*1.609344+COALESCE(furlang,0)*0.201168+COALESCE(foot,0)*0.0003048,3) END AS distance_km FROM kulavas WHERE kulava_id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='kulavas') ORDER BY chuki,canal,CAST(kulava_no AS TEXT)"),
              'villages'=>pims_all('SELECT village_id AS id,name,chuki,verification_status FROM villages ORDER BY name'),
              'cca_village_totals'=>pims_all('SELECT chuki,canal,village,COUNT(*) AS record_count,SUM(cca_hectare) AS cca_total,SUM(ppa_k_hectare) AS ppa_k_total,SUM(ppa_r_hectare) AS ppa_r_total FROM irrigation_records GROUP BY chuki,canal,village ORDER BY chuki,canal,village'),
              'kulava_village_totals'=>pims_all('SELECT l.kulava_id,i.chuki,i.canal,i.kulava_no,i.village,COUNT(*) AS record_count,SUM(i.cca_hectare) AS cca_total,SUM(i.ppa_k_hectare) AS ppa_k_total,SUM(i.ppa_r_hectare) AS ppa_r_total FROM record_kulava_links l JOIN irrigation_records i ON i.record_id=l.record_id GROUP BY l.kulava_id,i.village ORDER BY i.chuki,i.canal,CAST(i.kulava_no AS TEXT),i.village'),
              'khasra_kulava_totals'=>pims_all("SELECT kulava_id,COUNT(*) AS gata_count,SUM(area_hectare) AS rakva_total FROM pims_khasra_records WHERE kulava_id IS NOT NULL AND id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra') GROUP BY kulava_id"),
              'khasra_records'=>pims_all("SELECT p.id,p.chuki,p.village,p.khata_no,p.gata_no,p.area_hectare,p.field_no,p.crop_jins,p.bandobast_hectare,p.owner_details,p.remarks,p.kulava_id,p.shumar_no,p.gata_unique_code,p.inspection_date,p.length_value,p.width_value,p.tod_daal,p.action,k.canal AS canal,k.kulava_no AS kulava_no FROM pims_khasra_records p LEFT JOIN kulavas k ON k.kulava_id=p.kulava_id WHERE p.id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra') ORDER BY p.chuki,p.village,k.canal,k.kulava_no,p.gata_no"),
              'khasra_owners'=>pims_all('SELECT * FROM pims_khatedar_records WHERE active=1 ORDER BY khasra_record_id,shumar_no,id'),
              'khasra_crops'=>pims_all("SELECT * FROM pims_crop_records WHERE season IN ('खरीफ','रबी') ORDER BY khasra_record_id,fasli_year,CASE season WHEN 'खरीफ' THEN 1 WHEN 'रबी' THEN 2 END"),
              'khasra_mutations'=>pims_all('SELECT * FROM pims_mutation_records ORDER BY order_date DESC'),
              'khasra_mortgages'=>pims_all('SELECT * FROM pims_mortgage_records ORDER BY mortgage_date DESC'),
              'khasra_sources'=>pims_all('SELECT * FROM pims_revenue_sources ORDER BY record_date DESC'),
              'village_network'=>pims_all('SELECT chuki,village,canal,canal_type,kulava_no,COUNT(*) AS record_count,SUM(cca_hectare) AS cca_total,SUM(ppa_k_hectare) AS ppa_k_total,SUM(ppa_r_hectare) AS ppa_r_total FROM irrigation_records GROUP BY chuki,village,canal,canal_type,kulava_no ORDER BY chuki,village,canal,CAST(kulava_no AS INTEGER),kulava_no'),
              'stats'=>[
                'canals'=>(int)pims_scalar('SELECT count(*) FROM canals'),
                'kulavas'=>(int)pims_scalar('SELECT count(*) FROM kulavas')-count(pims_hidden('kulavas')),
                'villages'=>(int)pims_scalar('SELECT count(*) FROM villages'),
                'cca_records'=>(int)pims_scalar('SELECT count(*) FROM irrigation_records'),
                'water'=>(int)pims_scalar('SELECT count(*) FROM pims_water_records'),
                'work'=>(int)pims_scalar('SELECT count(*) FROM pims_daily_work'),
                'khasra'=>(int)pims_scalar('SELECT count(*) FROM pims_khasra_records'),
                'khasra_owners'=>(int)pims_scalar('SELECT count(*) FROM pims_khatedar_records WHERE active=1'),
                'crop_records'=>(int)pims_scalar('SELECT count(*) FROM pims_crop_records'),
                'contacts'=>(int)pims_scalar('SELECT count(*) FROM pims_farmer_contacts'),
                'missing_1434_rabi'=>(int)pims_scalar("SELECT count(*) FROM pims_khasra_records p WHERE NOT EXISTS (SELECT 1 FROM pims_crop_records cr WHERE cr.khasra_record_id=p.id AND cr.fasli_year=1434 AND cr.season='रबी')"),
                'missing_shares'=>(int)pims_scalar("SELECT count(*) FROM pims_khatedar_records WHERE active=1 AND (share_text IS NULL OR TRIM(share_text)='')"),
                'mapping_pending'=>(int)pims_scalar("SELECT count(*) FROM villages WHERE COALESCE(verification_status,'')='needs_verification'"),
                'khasra_without_owners'=>(int)pims_scalar("SELECT count(*) FROM pims_khasra_records p WHERE p.id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra') AND TRIM(COALESCE(p.owner_details,''))='' AND NOT EXISTS (SELECT 1 FROM pims_khatedar_records o WHERE o.khasra_record_id=p.id AND o.active=1)"),
                'khasra_owner_text_unstructured'=>(int)pims_scalar("SELECT count(*) FROM pims_khasra_records p WHERE p.id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra') AND TRIM(COALESCE(p.owner_details,''))<>'' AND NOT EXISTS (SELECT 1 FROM pims_khatedar_records o WHERE o.khasra_record_id=p.id AND o.active=1)"),
                'duplicate_gata_groups'=>(int)pims_scalar("SELECT count(*) FROM (SELECT village,gata_no FROM pims_khasra_records p WHERE p.id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra') GROUP BY village,gata_no HAVING count(*)>1)"),
                'duplicate_current_crops'=>(int)pims_scalar("SELECT count(*) FROM (SELECT khasra_record_id,fasli_year,season FROM pims_crop_records WHERE is_current=1 GROUP BY khasra_record_id,fasli_year,season HAVING count(*)>1)")
              ]
            ];
            pims_out($d);
        }
        if($path==='/api/contacts'){
            $source=pims_all(<<<'SQL'
SELECT o.name,o.father_name,o.farmer_serial_no,o.shumar_no,k.village,k.chuki,k.gata_no,k.mobile,
 k.id AS record_id,u.canal,u.kulava_no,(SELECT v.district FROM villages v WHERE v.name=k.village LIMIT 1) AS village_district
FROM pims_khatedar_records o JOIN pims_khasra_records k ON k.id=o.khasra_record_id
LEFT JOIN kulavas u ON u.kulava_id=k.kulava_id
WHERE o.active=1 AND k.id NOT IN (SELECT record_id FROM pims_hidden_records WHERE record_type='khasra')
ORDER BY k.village,o.farmer_serial_no,o.shumar_no,o.name
SQL);
            $grouped=[];
            foreach($source as $x){
                $fk=$x['farmer_serial_no']!==null?'SERIAL:'.$x['farmer_serial_no']:'NAME:'.pims_norm($x['name']).'|'.pims_norm($x['father_name']);
                $key=$x['village'].'|'.$fk;
                if(!isset($grouped[$key])){
                    $old=pims_one('SELECT * FROM pims_farmer_contacts WHERE village=? AND farmer_key=?',[$x['village'],$fk]);
                    $cid=$old['id']??pims_id('CONTACT-');
                    if(!$old)pims_exec('INSERT OR IGNORE INTO pims_farmer_contacts(id,village,farmer_key) VALUES(?,?,?)',[$cid,$x['village'],$fk]);
                    $grouped[$key]=['id'=>$cid,'farmer_key'=>$fk,'name'=>$x['name'],'father_name'=>$x['father_name'],
                      'district'=>($old['district']??'')?:($x['village_district']??''),'village'=>$x['village'],'chuki'=>$x['chuki'],
                      '_gatas'=>[],'_canals'=>[],'_kulavas'=>[],'contact_no'=>($old['contact_no']??'')?:'',
                      'post_office'=>$old['post_office']??'','_source_mobile'=>$x['mobile']??''];
                }
                if(($x['gata_no']??'')!=='')$grouped[$key]['_gatas'][(string)$x['gata_no']]=true;
                if(!empty($x['canal']))$grouped[$key]['_canals'][(string)$x['canal']]=true;
                if(($x['kulava_no']??'')!=='')$grouped[$key]['_kulavas'][(string)$x['kulava_no']]=true;
                if(empty($grouped[$key]['_source_mobile'])&&!empty($x['mobile']))$grouped[$key]['_source_mobile']=(string)$x['mobile'];
            }
            $result=[];
            foreach($grouped as $g){
                $nums=array_keys($g['_gatas']);usort($nums,function($a,$b){$an=ctype_digit((string)$a);$bn=ctype_digit((string)$b);return $an&&$bn?((int)$a<=>(int)$b):($an?-1:($bn?1:strcmp((string)$a,(string)$b)));});
                $canals=array_keys($g['_canals']);sort($canals,SORT_STRING);$kulavas=array_keys($g['_kulavas']);sort($kulavas,SORT_STRING);
                $g['gata_no']=implode(' / ',$nums);$g['canal']=implode(' / ',$canals);$g['kulava_no']=implode(' / ',$kulavas);
                if(!$g['contact_no'])$g['contact_no']=$g['_source_mobile'];
                unset($g['_gatas'],$g['_canals'],$g['_kulavas'],$g['_source_mobile']);$result[]=$g;
            }
            usort($result,fn($a,$b)=>strcmp(($a['village']??'').'|'.($a['name']??''),($b['village']??'').'|'.($b['name']??'')));
            pims_out($result);
        }
        if(str_starts_with($path,'/api/records/')){
            $kind=basename($path);$term=strtolower(trim((string)($qp['q']??'')));$chuki=trim((string)($qp['chuki']??''));
            if($kind==='kulavas'){
                $data=pims_all(<<<'SQL'
SELECT k.kulava_id AS id,k.chuki,k.canal,k.kulava_no,k.canal_type,k.bank,k.pipe_size,k.mile,k.furlang,k.foot,
CASE WHEN k.mile IS NULL AND k.furlang IS NULL AND k.foot IS NULL THEN NULL
ELSE ROUND(COALESCE(k.mile,0)*1.609344+COALESCE(k.furlang,0)*0.201168+COALESCE(k.foot,0)*0.0003048,3) END AS distance_km,
totals.cca_total,totals.ppa_k_total,totals.ppa_r_total
FROM kulavas k LEFT JOIN (
 SELECT l.kulava_id,SUM(i.cca_hectare) AS cca_total,SUM(i.ppa_k_hectare) AS ppa_k_total,SUM(i.ppa_r_hectare) AS ppa_r_total
 FROM record_kulava_links l JOIN irrigation_records i ON i.record_id=l.record_id GROUP BY l.kulava_id
) totals ON totals.kulava_id=k.kulava_id ORDER BY k.chuki,k.canal,k.kulava_id
SQL);
            }elseif($kind==='water')$data=pims_all('SELECT * FROM pims_water_records ORDER BY entry_date DESC,created_at DESC');
            elseif($kind==='work')$data=pims_all('SELECT * FROM pims_daily_work ORDER BY work_date DESC,created_at DESC');
            elseif($kind==='khasra')$data=pims_all('SELECT p.*,k.canal AS kulava_canal,k.kulava_no AS kulava_no FROM pims_khasra_records p LEFT JOIN kulavas k ON k.kulava_id=p.kulava_id ORDER BY p.village,p.khata_no,p.gata_no');
            else pims_out(['error'=>'Unknown record type'],404);
            $hidden=pims_hidden($kind);$data=array_values(array_filter($data,function($x)use($hidden,$chuki,$term){
                if(in_array($x['id']??null,$hidden,true))return false;
                if($chuki!==''&&($x['chuki']??null)!==$chuki)return false;
                if($term!==''){ $all=strtolower(implode(' ',array_map(fn($v)=>(string)($v??''),$x)));if(!str_contains($all,$term))return false;}
                return true;
            }));
            pims_out($data);
        }
        if($path==='/api/backup'){
            $tables=pims_all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            $backup=[];foreach($tables as $t){$name=$t['name'];$backup[$name]=pims_all('SELECT * FROM "'.str_replace('"','""',$name).'"');}
            $views=pims_all("SELECT name,sql FROM sqlite_master WHERE type='view' ORDER BY name");
            pims_out(['application'=>'PIMS','backup_type'=>'complete_table_export','created_at'=>pims_now(),
              'table_count'=>count($backup),'view_definitions'=>$views,
              'note'=>'All non-internal SQLite tables are included, including contacts, aliases, hidden records and original source archive tables.',
              'tables'=>$backup]);
        }
        pims_out(['error'=>'Unknown endpoint'],404);
    }
} catch(Throwable $e) {
    pims_out(['error'=>$e->getMessage()],500);
}


if($method==='POST'){
    try{
        $data=pims_body();$now=pims_now();$pdo=pims_db();
        if($path==='/api/gis/gata-register/import'){
            $vid=trim((string)($data['village_id']??''));
            $v=pims_one("SELECT village_id,chuki,name FROM villages WHERE village_id=? AND chuki IN ('Mundakheri','Umri')",[$vid]);
            if(!$v)pims_out(['error'=>'गाँव इन दोनों चौकियों में नहीं मिला।'],404);
            $nums=$data['gata_numbers']??[];
            if(!is_array($nums))pims_out(['error'=>'गाटा नंबरों की सूची भेजें।'],400);
            $added=0;$present=0;$seen=[];
            foreach($nums as $z){
                $n=trim((string)($z??''));if($n===''||isset($seen[$n]))continue;$seen[$n]=true;
                if(pims_one('SELECT 1 FROM pims_gata_register WHERE chuki=? AND village=? AND gata_no=?',[$v['chuki'],$v['name'],$n])){$present++;continue;}
                pims_exec("INSERT INTO pims_gata_register(id,chuki,village,gata_no,source_status,source_ref,created_at,updated_at) VALUES(?,?,?,?, 'MANUAL_NUMBER_ENTRY_NEEDS_SOURCE_CHECK',?,?,?)",
                    [pims_id('GATA-',18),$v['chuki'],$v['name'],$n,(string)($data['source_ref']??'User-entered list'),$now,$now]);
                $added++;
            }
            pims_out(['ok'=>true,'added'=>$added,'already_present'=>$present,'village'=>$v['name']]);
        }
        if($path==='/api/gis/gata-command'){
            $pid=trim((string)($data['plot_id']??''));$p=pims_one('SELECT * FROM pims_gata_register WHERE id=?',[$pid]);
            if(!$p)pims_out(['error'=>'गाटा रिकॉर्ड नहीं मिला।'],404);
            $kid=trim((string)($data['kulava_id']??''));$kid=$kid!==''?$kid:null;
            if($kid&&!pims_one('SELECT 1 FROM kulavas WHERE kulava_id=? AND chuki=?',[$kid,$p['chuki']]))pims_out(['error'=>'कुलावा इस चौकी का नहीं है।'],400);
            $confirm=!empty($data['confirm']);
            if($confirm&&!$kid)pims_out(['error'=>'पुष्टि से पहले कुलावा चुनें।'],400);
            pims_exec('UPDATE pims_gata_register SET assigned_kulava_id=?,is_confirmed=?,confirmed_at=?,confirmed_by=?,confirmation_note=?,updated_at=? WHERE id=?',
                [$kid,$confirm?1:0,$confirm?$now:null,$confirm?'PIMS local user confirmation':null,trim((string)($data['confirmation_note']??''))?:null,$now,$pid]);
            $n=pims_rebuild_command_areas($now,$pid);pims_out(['ok'=>true,'plot_id'=>$pid,'confirmed'=>$confirm,'command_area_features'=>$n]);
        }
        if($path==='/api/gis/command-areas/rebuild'){
            $n=pims_rebuild_command_areas($now);pims_out(['ok'=>true,'command_area_features'=>$n]);
        }
        if($path==='/api/gis/layers'){
            $name=trim((string)($data['name']??''));$type=strtolower((string)($data['geometry_type']??''));$color=(string)($data['color']??'#64748b');
            $key=strtoupper((string)($data['layer_key']??'CUSTOM'));
            if($name===''||!in_array($type,['point','line','polygon'],true))pims_out(['error'=>'Layer name and valid geometry type are required'],400);
            if(!in_array($key,['CANAL_NETWORK','KULAVA_NETWORK','VILLAGE_BOUNDARY','GATA_FIELD','STRUCTURE_POINT','CUSTOM'],true))$key='CUSTOM';
            if(pims_one('SELECT 1 FROM pims_gis_layers WHERE name=?',[$name]))pims_out(['error'=>'A layer with this name already exists'],409);
            $lid=pims_id('LAYER-');$order=(int)pims_scalar('SELECT COALESCE(MAX(sort_order),0)+10 FROM pims_gis_layers');
            pims_exec('INSERT INTO pims_gis_layers(id,name,geometry_type,color,visible,created_at,updated_at,layer_key,sort_order,scope_chuki,scope_canal_id,parent_layer_id,is_system) VALUES(?,?,?,?,1,?,?,?,?,?,?,?,0)',
                [$lid,$name,$type,$color,$now,$now,$key,$order,$data['scope_chuki']??null,$data['scope_canal_id']??null,$data['parent_layer_id']??null]);
            pims_out(['ok'=>true,'id'=>$lid]);
        }
        if($path==='/api/gis/features'){
            $lid=trim((string)($data['layer_id']??''));$name=trim((string)($data['feature_name']??''));$coords=$data['coordinates']??[];
            $layer=pims_one('SELECT geometry_type,layer_key FROM pims_gis_layers WHERE id=?',[$lid]);
            if(!$layer)pims_out(['error'=>'GIS layer not found'],404);
            $key=$layer['layer_key']?:'CUSTOM';$required=['CANAL_NETWORK'=>'canal_id','KULAVA_NETWORK'=>'kulava_id','VILLAGE_BOUNDARY'=>'village_id','GATA_FIELD'=>'gata_record_id'];
            if(isset($required[$key])&&empty($data[$required[$key]]))pims_out(['error'=>'Required linked record is missing; feature save cancelled'],400);
            $minimum=$layer['geometry_type']==='point'?1:($layer['geometry_type']==='line'?2:3);
            if($name===''||!is_array($coords)||count($coords)<$minimum)pims_out(['error'=>'Feature name and enough geometry points are required'],400);
            $clean=[];
            foreach($coords as $pt){
                if(!is_array($pt)||count($pt)<2)pims_out(['error'=>'Invalid coordinates'],400);
                $lat=(float)$pt[0];$lng=(float)$pt[1];if($lat< -90||$lat>90||$lng< -180||$lng>180)pims_out(['error'=>'Invalid coordinates'],400);
                $clean[]=[$lat,$lng];
            }
            $fid=pims_id('GFEATURE-');
            $fields=['canal_id','canal_name','kulava_id','kulava_no','village_id','village_name','gata_record_id','gata_no','khata_no','area_hectare','verification_status','source_ref'];
            $vals=[];foreach($fields as $f)$vals[]=$data[$f]??null;
            $props=json_encode($data['properties']??[],JSON_UNESCAPED_UNICODE);
            $sql='INSERT INTO pims_gis_features(id,layer_id,feature_name,chuki,geometry_json,created_at,updated_at,'.implode(',',$fields).',properties_json) VALUES('.implode(',',array_fill(0,7+count($fields)+1,'?')).')';
            pims_exec($sql,array_merge([$fid,$lid,$name,trim((string)($data['chuki']??''))?:null,json_encode($clean),$now,$now],$vals,[$props]));
            if($key==='GATA_FIELD')pims_rebuild_command_areas($now,trim((string)($data['gata_record_id']??''))?:null);
            pims_out(['ok'=>true,'id'=>$fid]);
        }
        if($path==='/api/gis/layers/update'){
            $lid=trim((string)($data['id']??''));if(!pims_one('SELECT 1 FROM pims_gis_layers WHERE id=?',[$lid]))pims_out(['error'=>'GIS layer not found'],404);
            if(array_key_exists('visible',$data))pims_exec('UPDATE pims_gis_layers SET visible=?,updated_at=? WHERE id=?',[!empty($data['visible'])?1:0,$now,$lid]);
            if(array_key_exists('sort_order',$data))pims_exec('UPDATE pims_gis_layers SET sort_order=?,updated_at=? WHERE id=?',[(int)$data['sort_order'],$now,$lid]);
            pims_out(['ok'=>true,'id'=>$lid]);
        }
        if($path==='/api/gis/layers/delete'){
            $lid=trim((string)($data['id']??''));$r=pims_one('SELECT is_system FROM pims_gis_layers WHERE id=?',[$lid]);
            if(!$r)pims_out(['error'=>'GIS layer not found'],404);
            if((int)$r['is_system']===1)pims_out(['error'=>'System layers cannot be deleted'],403);
            $pdo->beginTransaction();pims_exec('DELETE FROM pims_gis_features WHERE layer_id=?',[$lid]);pims_exec('DELETE FROM pims_gis_layers WHERE id=?',[$lid]);$pdo->commit();
            pims_out(['ok'=>true,'id'=>$lid]);
        }
        if($path==='/api/gis/features/update'){
            $fid=trim((string)($data['id']??''));$r=pims_one('SELECT l.geometry_type FROM pims_gis_features f JOIN pims_gis_layers l ON l.id=f.layer_id WHERE f.id=?',[$fid]);
            if(!$r)pims_out(['error'=>'GIS feature not found'],404);
            $min=$r['geometry_type']==='point'?1:($r['geometry_type']==='line'?2:3);$count=0;
            $cleanFn=function($v)use(&$cleanFn,&$count){
                if(!is_array($v))throw new RuntimeException('Invalid geometry coordinates');
                if(count($v)>=2&&(is_numeric($v[0])&&is_numeric($v[1]))){
                    $lat=(float)$v[0];$lng=(float)$v[1];if($lat< -90||$lat>90||$lng< -180||$lng>180)throw new RuntimeException('Invalid coordinates');
                    $count++;return [$lat,$lng];
                }
                $out=[];foreach($v as $item)$out[]=$cleanFn($item);return $out;
            };
            try{$clean=$cleanFn($data['coordinates']??[]);}catch(Throwable $e){pims_out(['error'=>$e->getMessage()],400);}
            if($count<$min)pims_out(['error'=>'Insufficient geometry vertices'],400);
            pims_exec('UPDATE pims_gis_features SET geometry_json=?,updated_at=? WHERE id=?',[json_encode($clean),$now,$fid]);
            pims_rebuild_command_areas($now);pims_out(['ok'=>true,'id'=>$fid]);
        }
        if($path==='/api/gis/features/delete'){
            $fid=trim((string)($data['id']??''));if(!pims_exec('DELETE FROM pims_gis_features WHERE id=?',[$fid]))pims_out(['error'=>'GIS feature not found'],404);
            pims_rebuild_command_areas($now);pims_out(['ok'=>true,'id'=>$fid]);
        }

        if($path==='/api/map/points'){
            $title=trim((string)($data['title']??''));if($title==='')pims_out(['error'=>'नाम / पहचान भरना आवश्यक है'],400);
            $lat=(float)($data['lat']??NAN);$lng=(float)($data['lng']??NAN);
            if($lat< -90||$lat>90||$lng< -180||$lng>180)pims_out(['error'=>'अक्षांश / देशांतर सही नहीं है'],400);
            $pid=trim((string)($data['id']??''));$fields=['title','point_type','chuki','canal','kulava_no','village','gata_no','lat','lng','notes'];
            $vals=[$title];foreach(array_slice($fields,1,6) as $f)$vals[]=trim((string)($data[$f]??''))?:null;
            $vals[]=$lat;$vals[]=$lng;$vals[]=trim((string)($data['notes']??''))?:null;
            $exists=$pid!==''&&pims_one('SELECT 1 FROM pims_map_points WHERE id=?',[$pid]);
            if($exists){pims_exec('UPDATE pims_map_points SET title=?,point_type=?,chuki=?,canal=?,kulava_no=?,village=?,gata_no=?,lat=?,lng=?,notes=?,updated_at=? WHERE id=?',array_merge($vals,[$now,$pid]));}
            else{$pid=pims_id('MAP-');pims_exec('INSERT INTO pims_map_points(id,title,point_type,chuki,canal,kulava_no,village,gata_no,lat,lng,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge([$pid],$vals,[$now,$now]));}
            pims_out(['ok'=>true,'id'=>$pid,'updated'=>(bool)$exists]);
        }
        if($path==='/api/map/routes'||$path==='/api/map/kulava-routes'){
            $isKulava=$path==='/api/map/kulava-routes';$name=trim((string)($data['route_name']??''));$no=trim((string)($data['kulava_no']??''));$canal=trim((string)($data['canal_name']??''));$coords=$data['coordinates']??[];
            if($name===''||($isKulava?$no==='':$canal==='')||!is_array($coords)||count($coords)<2)pims_out(['error'=>'रूट नाम, नहर/कुलावा और कम से कम दो मैप पॉइंट आवश्यक हैं'],400);
            $clean=[];foreach($coords as $pt){if(!is_array($pt)||count($pt)<2)pims_out(['error'=>'गलत निर्देशांक'],400);$lat=(float)$pt[0];$lng=(float)$pt[1];if($lat< -90||$lat>90||$lng< -180||$lng>180)pims_out(['error'=>'गलत निर्देशांक'],400);$clean[]=[$lat,$lng];}
            $rid=trim((string)($data['id']??''));$table=$isKulava?'pims_map_kulava_routes':'pims_map_routes';
            $vals=[$name,trim((string)($data['chuki']??''))?:null,trim((string)($data['canal_id']??''))?:null,$isKulava?(trim((string)($data['canal_name']??''))?:null):$canal,
                trim((string)($data['kulava_id']??''))?:null,$no!==''?$no:(trim((string)($data['kulava_no']??''))?:null),
                (float)($data['start_chainage_km']??0),json_encode($clean,JSON_UNESCAPED_UNICODE),(float)($data['total_length_m']??0),trim((string)($data['notes']??''))?:null];
            $exists=$rid!==''&&pims_one("SELECT 1 FROM $table WHERE id=?",[$rid]);
            if($exists){
                pims_exec("UPDATE $table SET route_name=?,chuki=?,canal_id=?,canal_name=?,kulava_id=?,kulava_no=?,start_chainage_km=?,geometry_json=?,total_length_m=?,notes=?,updated_at=? WHERE id=?",array_merge($vals,[$now,$rid]));
            }else{
                $rid=pims_id($isKulava?'KROUTE-':'ROUTE-');
                pims_exec("INSERT INTO $table(id,route_name,chuki,canal_id,canal_name,kulava_id,kulava_no,start_chainage_km,geometry_json,total_length_m,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",array_merge([$rid],$vals,[$now,$now]));
            }
            pims_out(['ok'=>true,'id'=>$rid,'updated'=>(bool)$exists]);
        }
        if($path==='/api/map/fields'){
            $name=trim((string)($data['field_name']??''));$coords=$data['coordinates']??[];
            if($name===''||!is_array($coords)||count($coords)<3)pims_out(['error'=>'खेत नाम/नंबर और कम से कम तीन मैप पॉइंट आवश्यक हैं'],400);
            $clean=[];foreach($coords as $pt){if(!is_array($pt)||count($pt)<2)pims_out(['error'=>'गलत निर्देशांक'],400);$lat=(float)$pt[0];$lng=(float)$pt[1];if($lat< -90||$lat>90||$lng< -180||$lng>180)pims_out(['error'=>'गलत निर्देशांक'],400);$clean[]=[$lat,$lng];}
            $fid=trim((string)($data['id']??''));$vals=[$name,trim((string)($data['chuki']??''))?:null,trim((string)($data['village']??''))?:null,
                trim((string)($data['canal_id']??''))?:null,trim((string)($data['canal_name']??''))?:null,trim((string)($data['kulava_id']??''))?:null,
                trim((string)($data['kulava_no']??''))?:null,trim((string)($data['gata_no']??''))?:null,trim((string)($data['khata_no']??''))?:null,
                ($data['area_hectare']??'')!==''?(float)$data['area_hectare']:null,json_encode($clean),trim((string)($data['notes']??''))?:null];
            $exists=$fid!==''&&pims_one('SELECT 1 FROM pims_map_fields WHERE id=?',[$fid]);
            if($exists)pims_exec('UPDATE pims_map_fields SET field_name=?,chuki=?,village=?,canal_id=?,canal_name=?,kulava_id=?,kulava_no=?,gata_no=?,khata_no=?,area_hectare=?,geometry_json=?,notes=?,updated_at=? WHERE id=?',array_merge($vals,[$now,$fid]));
            else{$fid=pims_id('FIELD-');pims_exec('INSERT INTO pims_map_fields(id,field_name,chuki,village,canal_id,canal_name,kulava_id,kulava_no,gata_no,khata_no,area_hectare,geometry_json,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',array_merge([$fid],$vals,[$now,$now]));}
            pims_out(['ok'=>true,'id'=>$fid,'updated'=>(bool)$exists]);
        }
        if($path==='/api/map/fields/delete'){
            $fid=(string)($data['id']??'');if(!pims_exec('DELETE FROM pims_map_fields WHERE id=?',[$fid]))pims_out(['error'=>'मैप खेत नहीं मिला'],404);pims_out(['ok'=>true,'id'=>$fid]);
        }
        if($path==='/api/map/kulava-routes/delete'){
            $rid=(string)($data['id']??'');if(!pims_exec('DELETE FROM pims_map_kulava_routes WHERE id=?',[$rid]))pims_out(['error'=>'कुलावा रूट नहीं मिला'],404);pims_out(['ok'=>true,'id'=>$rid]);
        }
        if($path==='/api/map/routes/delete'){
            $rid=(string)($data['id']??'');if(!pims_exec('DELETE FROM pims_map_routes WHERE id=?',[$rid]))pims_out(['error'=>'रूट नहीं मिला'],404);pims_out(['ok'=>true,'id'=>$rid]);
        }
        if($path==='/api/map/delete'){
            $pid=(string)($data['id']??'');if(!pims_exec('DELETE FROM pims_map_points WHERE id=?',[$pid]))pims_out(['error'=>'मैप लोकेशन नहीं मिली'],404);pims_out(['ok'=>true,'id'=>$pid]);
        }
        if($path==='/api/save/contact'){
            $cid=(string)($data['id']??'');$no=trim((string)($data['contact_no']??''));if(!pims_exec('UPDATE pims_farmer_contacts SET contact_no=?,updated_at=? WHERE id=?',[$no,$now,$cid]))pims_out(['error'=>'किसान संपर्क रिकॉर्ड नहीं मिला; सूची अपडेट करें'],404);pims_out(['ok'=>true,'id'=>$cid]);
        }
        if($path==='/api/save/khatedar'){
            $oid=(string)($data['id']??'');$jati=trim((string)($data['jati']??''));if(!pims_exec('UPDATE pims_khatedar_records SET jati=? WHERE id=? AND active=1',[$jati,$oid]))pims_out(['error'=>'खातेदार रिकॉर्ड नहीं मिला'],404);pims_out(['ok'=>true,'id'=>$oid]);
        }
        if($path==='/api/save/crop'){
            $rid=(string)($data['id']??pims_id('CROP-'));
            $fields=['khasra_record_id','fasli_year','season','crop_name','covered_area','unirrigated_area','irrigated_area','irrigation_source','is_current','entry_status','source_ref'];
            $vals=[];foreach($fields as $f)$vals[]=$data[$f]??null;
            if(empty($data['khasra_record_id'])||empty($data['fasli_year'])||!in_array($data['season']??null,['खरीफ','रबी'],true))pims_out(['error'=>'फसली वर्ष और खरीफ/रबी मौसम भरना आवश्यक है'],400);
            if(!empty($data['is_current']))pims_exec('UPDATE pims_crop_records SET is_current=0 WHERE khasra_record_id=? AND fasli_year=? AND season=? AND id<>?',[$data['khasra_record_id'],(int)$data['fasli_year'],$data['season'],$rid]);
            $exists=pims_one('SELECT 1 FROM pims_crop_records WHERE id=?',[$rid]);
            if($exists){$sets=implode(',',array_map(fn($f)=>$f.'=?',$fields));pims_exec("UPDATE pims_crop_records SET $sets WHERE id=?",array_merge($vals,[$rid]));}
            else{$cols=implode(',',$fields);$marks=implode(',',array_fill(0,count($fields)+1,'?'));pims_exec("INSERT INTO pims_crop_records(id,$cols) VALUES($marks)",array_merge([$rid],$vals));}
            pims_out(['ok'=>true,'id'=>$rid]);
        }
        if($path==='/api/delete/crop'){
            $rid=(string)($data['id']??'');if($rid==='')pims_out(['error'=>'फसल रिकॉर्ड की पहचान नहीं मिली'],400);
            if(!pims_exec('DELETE FROM pims_crop_records WHERE id=?',[$rid]))pims_out(['error'=>'फसल रिकॉर्ड नहीं मिला'],404);
            pims_out(['ok'=>true,'deleted'=>$rid]);
        }
        if(str_starts_with($path,'/api/save/')){
            $kind=basename($path);
            if($kind==='kulavas'){
                $rid=(string)($data['id']??pims_id('KULAVA-',10));$fields=['chuki','canal','kulava_no','canal_type','bank','pipe_size','mile','furlang','foot'];$vals=[];foreach($fields as $f)$vals[]=$data[$f]??null;
                $exists=pims_one('SELECT 1 FROM kulavas WHERE kulava_id=?',[$rid]);
                if($exists)pims_exec('UPDATE kulavas SET chuki=?,canal=?,kulava_no=?,canal_type=?,bank=?,pipe_size=?,mile=?,furlang=?,foot=? WHERE kulava_id=?',array_merge($vals,[$rid]));
                else pims_exec('INSERT INTO kulavas(kulava_id,legacy_id,chuki,canal,kulava_no,canal_type,bank,pipe_size,mile,furlang,foot) VALUES(?,NULL,?,?,?,?,?,?,?,?,?)',array_merge([$rid],$vals));
            }elseif($kind==='water'||$kind==='work'){
                $isWater=$kind==='water';if($isWater){$canalName=trim((string)($data['canal']??''));$minor=pims_one('SELECT canal_id FROM canals WHERE lower(trim(name))=lower(trim(?)) AND lower(COALESCE(canal_type,?)) LIKE ? LIMIT 1',[$canalName,'','%minor%']);if(!$minor)pims_out(['error'=>'केवल माइनर नहर की रीडिंग दर्ज की जा सकती है'],400);if(trim((string)($data['head_cusec']??''))==''||trim((string)($data['tail_cusec']??''))=='')pims_out(['error'=>'Head और Tail दोनों Reading भरें'],400);}$rid=(string)($data['id']??pims_id($isWater?'WATER-':'WORK-'));
                $fields=$isWater?['entry_date','chuki','canal','kulava_id','kulava_no','village','start_time','end_time','head_cusec','tail_cusec','water_status','remarks']:
                    ['work_date','chuki','canal','village','work_type','work_details','action_taken','next_step'];
                $table=$isWater?'pims_water_records':'pims_daily_work';$vals=[];foreach($fields as $f)$vals[]=$data[$f]??null;
                $exists=pims_one("SELECT 1 FROM $table WHERE id=?",[$rid]);
                if($exists){$sets=implode(',',array_map(fn($f)=>$f.'=?',$fields));pims_exec("UPDATE $table SET $sets,updated_at=? WHERE id=?",array_merge($vals,[$now,$rid]));}
                else{$cols=implode(',',$fields);$marks=implode(',',array_fill(0,count($fields)+3,'?'));pims_exec("INSERT INTO $table(id,$cols,created_at,updated_at) VALUES($marks)",array_merge([$rid],$vals,[$now,$now]));}
            }elseif($kind==='khasra'){
                $rid=(string)($data['id']??pims_id('KHASRA-'));
                $fields=['chuki','village','khata_no','gata_no','field_no','area_hectare','bandobast_hectare','crop_jins','owner_details','mobile','kulava_id','remarks','inspection_date','length_value','width_value','tod_daal','action'];
                $vals=[];foreach($fields as $f)$vals[]=$data[$f]??null;
                foreach(['area_hectare','length_value','width_value'] as $key){$idx=array_search($key,$fields,true);$vals[$idx]=($vals[$idx]===null||$vals[$idx]==='')?null:(float)$vals[$idx];}
                $vals[array_search('inspection_date',$fields,true)]=$data['inspection_date']??null;
                $vals[array_search('bandobast_hectare',$fields,true)]=null;
                $existing=pims_one('SELECT village,shumar_no FROM pims_khasra_records WHERE id=?',[$rid]);
                if($existing){
                    $sets=implode(',',array_map(fn($f)=>$f.'=?',$fields));pims_exec("UPDATE pims_khasra_records SET $sets,updated_at=? WHERE id=?",array_merge($vals,[$now,$rid]));
                    if($existing['village']!==($data['village']??null)){
                        $next=(int)pims_scalar('SELECT COALESCE(MAX(shumar_no),0)+1 FROM pims_khasra_records WHERE village=? AND id<>?',[$data['village']??null,$rid]);
                        pims_exec('UPDATE pims_khasra_records SET shumar_no=? WHERE id=?',[$next,$rid]);
                    }
                }else{
                    $next=(int)pims_scalar('SELECT COALESCE(MAX(shumar_no),0)+1 FROM pims_khasra_records WHERE village=?',[$data['village']??null]);
                    $cols=implode(',',array_merge($fields,['shumar_no']));$marks=implode(',',array_fill(0,count($fields)+4,'?'));
                    pims_exec("INSERT INTO pims_khasra_records(id,$cols,created_at,updated_at) VALUES($marks)",array_merge([$rid],$vals,[$next,$now,$now]));
                }
                $ownerCount=(int)pims_scalar('SELECT COUNT(*) FROM pims_khatedar_records WHERE khasra_record_id=? AND active=1',[$rid]);
                $ownerText=trim((string)($data['owner_details']??''));
                if($ownerCount===0&&$ownerText!==''){
                    $created=[];
                    foreach(preg_split('/\r\n|\r|\n/',$ownerText) as $line){
                        $parts=explode('|',$line,2);$on=trim($parts[0]??'');$father=trim($parts[1]??'');
                        if($on==='')continue;$fk=pims_norm($on).'|'.pims_norm($father);if(isset($created[$fk]))continue;$created[$fk]=true;
                        $village=$data['village']??'';
                        $alias=pims_one('SELECT shumar_no,farmer_serial_no FROM pims_village_farmer_aliases WHERE village=? AND alias_key=?',[$village,$fk]);
                        if($alias){$farmerNo=$alias['farmer_serial_no'];}
                        else{
                            $known=pims_one('SELECT serial_no FROM pims_village_farmer_numbers WHERE village=? AND farmer_key=?',[$village,$fk]);
                            if($known)$farmerNo=$known['serial_no'];
                            else{
                                $farmerNo=(int)pims_scalar('SELECT COALESCE(MAX(serial_no),0)+1 FROM pims_village_farmer_numbers WHERE village=?',[$village]);
                                pims_exec('INSERT INTO pims_village_farmer_numbers(village,farmer_key,farmer_name,father_name,serial_no) VALUES(?,?,?,?,?)',[$village,$fk,$on,$father,$farmerNo]);
                            }
                        }
                        $shumar=(int)pims_scalar('SELECT COALESCE(MAX(o.shumar_no),0)+1 FROM pims_khatedar_records o JOIN pims_khasra_records k ON k.id=o.khasra_record_id WHERE k.village=?',[$village]);
                        pims_exec('INSERT OR REPLACE INTO pims_village_farmer_aliases(village,alias_key,canonical_key,shumar_no,farmer_serial_no) VALUES(?,?,?,?,?)',[$village,$fk,$fk,$shumar,$farmerNo]);
                        pims_exec("INSERT INTO pims_khatedar_records(id,khasra_record_id,name,father_name,active,source_ref,farmer_serial_no,shumar_no) VALUES(?,?,?,?,1,'Khasra owner list',?,?)",
                            [pims_id('OWNER-'),$rid,$on,$father,$farmerNo,$shumar]);
                    }
                }
                $group=[$data['chuki']??null,$data['village']??null,$data['gata_no']??null,$data['khata_no']??null];
                $total=(float)pims_scalar('SELECT COALESCE(SUM(area_hectare),0) FROM pims_khasra_records WHERE chuki IS ? AND village IS ? AND gata_no IS ? AND khata_no IS ?',$group);
                $fieldNo=trim((string)($data['field_no']??''));
                if($fieldNo===''||str_ends_with($fieldNo,'/1'))pims_exec('UPDATE pims_khasra_records SET bandobast_hectare=? WHERE id=?',[$total,$rid]);
                else pims_exec("UPDATE pims_khasra_records SET bandobast_hectare=? WHERE chuki IS ? AND village IS ? AND gata_no IS ? AND khata_no IS ? AND TRIM(COALESCE(field_no,'')) LIKE '%/1'",array_merge([$total],$group));
            }else pims_out(['error'=>'Unknown record type'],404);
            pims_out(['ok'=>true,'id'=>$rid]);
        }
        pims_out(['error'=>'Unknown endpoint'],404);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();pims_out(['error'=>$e->getMessage()],400);}
}

if($method==='DELETE'){
    $parts=array_values(array_filter(explode('/',$path),fn($x)=>$x!==''));
    if(count($parts)!==4||$parts[0]!=='api'||$parts[1]!=='delete')pims_out(['error'=>'Unknown endpoint'],404);
    $kind=$parts[2];$rid=$parts[3];$map=['kulavas'=>'kulavas','water'=>'pims_water_records','work'=>'pims_daily_work','khasra'=>'pims_khasra_records'];
    if(!isset($map[$kind]))pims_out(['error'=>'Unknown record type'],404);
    try{
        $table=$map[$kind];$key=$kind==='kulavas'?'kulava_id':'id';
        $rec=pims_one('SELECT * FROM "'.$table.'" WHERE "'.$key.'"=?',[$rid]);
        if(!$rec)pims_out(['error'=>'Record not found'],404);
        pims_exec('INSERT OR REPLACE INTO pims_hidden_records(record_type,record_id,payload_json,deleted_at) VALUES(?,?,?,?)',
            [$kind,$rid,json_encode($rec,JSON_UNESCAPED_UNICODE),pims_now()]);
        pims_out(['ok'=>true]);
    }catch(Throwable $e){pims_out(['error'=>$e->getMessage()],400);}
}

pims_out(['error'=>'Method not allowed'],405);
