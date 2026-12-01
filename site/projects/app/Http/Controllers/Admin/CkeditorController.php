<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
  
class CkeditorController extends Controller{

    public function index(){
        return redirect('/admin/cms');
    }
  
   public function upload(Request $request)
    {
        $request->validate(['upload' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:10240']);
        $asset = app(\App\Services\Media\MediaLibrary::class)->upload($request->file('upload'));
        $url = asset($asset->path);
        if (!$request->filled('CKEditorFuncNum')) {
            return response()->json(['uploaded' => 1, 'fileName' => $asset->name, 'url' => $url]);
        }
        $function = (int) $request->input('CKEditorFuncNum');
        $encodedUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        return response("<script>window.parent.CKEDITOR.tools.callFunction({$function}, {$encodedUrl}, 'Image uploaded successfully')</script>")
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
