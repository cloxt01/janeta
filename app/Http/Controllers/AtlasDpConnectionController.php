<?php
namespace App\Http\Controllers;
use App\Models\AtlasMapFeature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class AtlasDpConnectionController extends Controller {
 public function index() { return response()->json(['data'=>DB::table('atlas_dp_connections')->orderBy('id')->get()]); }
 public function store(Request $request) {
  $d=$request->validate([
   'dp_feature_id'=>'required|integer|min:1','cable_id'=>'required|integer|min:1',
   'core_number'=>'nullable|integer|min:1|max:10000','direction'=>'required|in:incoming,outgoing',
   'splitter'=>'nullable|string|max:30','port_number'=>'nullable|integer|min:1|max:10000','notes'=>'nullable|string|max:1000'
  ]);
  $dp=AtlasMapFeature::find($d['dp_feature_id']);
  if (!$dp || !in_array($dp->type,['dp','odp','closure_dp'],true) || ($dp->geometry['type']??null)!=='Point') throw ValidationException::withMessages(['dp_feature_id'=>'DP tidak ditemukan.']);
  $c=DB::table('atlas_cables')->where('id',$d['cable_id'])->first();
  $side=$d['direction']==='incoming'?'destination':'source';
  if (!$c || $c->{$side.'_type'}!=='dp' || (int)$c->{$side.'_id'}!==(int)$dp->id) throw ValidationException::withMessages(['cable_id'=>'Kabel tidak terhubung ke DP pada arah tersebut.']);
  if (isset($d['core_number']) && $c->cores && $d['core_number']>$c->cores) throw ValidationException::withMessages(['core_number'=>'Nomor core melebihi kapasitas kabel.']);
  if (DB::table('atlas_dp_connections')->where('dp_feature_id',$dp->id)->where('cable_id',$c->id)->where('direction',$d['direction'])->where('core_number',$d['core_number']??null)->where('port_number',$d['port_number']??null)->exists()) throw ValidationException::withMessages(['cable_id'=>'Koneksi sudah tercatat.']);
  $id=DB::table('atlas_dp_connections')->insertGetId($d+['created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
  return response()->json(['id'=>$id],201);
 }
 public function destroy(int $connection) {
  abort_unless(DB::table('atlas_dp_connections')->where('id',$connection)->delete(),404);
  return response()->json(['message'=>'Koneksi dihapus.']);
 }
}
