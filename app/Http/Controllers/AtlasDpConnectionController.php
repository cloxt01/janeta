<?php
namespace App\\Http\\Controllers;
use App\\Models\\AtlasMapFeature;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;
class AtlasDpConnectionController extends Controller {
 public function index() { return response()->json(['data'=>DB::table('atlas_dp_connections')->orderBy('id')->get()]); }
 public function store(Request $request) {
  $d=$request->validate([
   'dp_feature_id'=>'required|integer|min:1','cable_id'=>'required|integer|min:1',
   'connection_type'=>'nullable|in:endpoint,midspan',
   'tap_coordinates'=>'required_if:connection_type,midspan|nullable|array|size:2',
   'tap_coordinates.0'=>'required_with:tap_coordinates|numeric|between:-180,180',
   'tap_coordinates.1'=>'required_with:tap_coordinates|numeric|between:-90,90',
   'core_number'=>'nullable|integer|min:1|max:10000','direction'=>'required|in:incoming,outgoing',
   'splitter'=>'nullable|string|max:30','port_number'=>'nullable|integer|min:1|max:10000','notes'=>'nullable|string|max:1000'
  ]);
  $d['connection_type']=$d['connection_type']??'endpoint';
  $dp=AtlasMapFeature::find($d['dp_feature_id']);
  if (!$dp || !in_array($dp->type,['dp','odp','closure_dp'],true) || ($dp->geometry['type']??null)!=='Point') throw ValidationException::withMessages(['dp_feature_id'=>'DP tidak ditemukan.']);
  $c=DB::table('atlas_cables')->where('id',$d['cable_id'])->first();
  if (!$c) throw ValidationException::withMessages(['cable_id'=>'Kabel tidak ditemukan.']);
  if ($d['connection_type']==='endpoint') {
   $side=$d['direction']==='incoming'?'destination':'source';
   if ($c->{$side.'_type'}!=='dp' || (int)$c->{$side.'_id'}!==(int)$dp->id) throw ValidationException::withMessages(['cable_id'=>'Kabel tidak terhubung ke DP pada arah tersebut.']);
  } else {
   $geometry=json_decode($c->geometry,true);
   if (($geometry['type']??null)!=='LineString' || count($geometry['coordinates']??[])<2) throw ValidationException::withMessages(['cable_id'=>'Geometri jalur kabel tidak valid untuk sambungan mid-span.']);
   $d['tap_coordinates']=json_encode($d['tap_coordinates'],JSON_THROW_ON_ERROR);
  }
  if (isset($d['core_number']) && $c->cores && $d['core_number']>$c->cores) throw ValidationException::withMessages(['core_number'=>'Nomor core melebihi kapasitas kabel.']);
  $duplicate=DB::table('atlas_dp_connections')->where('dp_feature_id',$dp->id)->where('cable_id',$c->id)->where('connection_type',$d['connection_type'])->where('core_number',$d['core_number']??null)->where('port_number',$d['port_number']??null);
  if ($d['connection_type']==='midspan') $duplicate->where('tap_coordinates',$d['tap_coordinates']);
  if ($duplicate->exists()) throw ValidationException::withMessages(['cable_id'=>'Koneksi sudah tercatat.']);
  unset($d['tap_coordinates']);
  $d['tap_coordinates']=$request->input('tap_coordinates') ? json_encode($request->input('tap_coordinates'),JSON_THROW_ON_ERROR) : null;
  $id=DB::table('atlas_dp_connections')->insertGetId($d+['created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
  return response()->json(['id'=>$id],201);
 }
 public function destroy(int $connection) {
  abort_unless(DB::table('atlas_dp_connections')->where('id',$connection)->delete(),404);
  return response()->json(['message'=>'Koneksi dihapus.']);
 }
}