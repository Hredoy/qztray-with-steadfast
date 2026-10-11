<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalog\ProductExcel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProductImportController extends Controller
{
    public function show()
    {
        return Inertia::render('Products/Import', ['preview' => session('preview')]);
    }

    public function export(ProductExcel $excel)
    {
        $path = tempnam(sys_get_temp_dir(), 'pe').'.xlsx';
        $excel->export($path);

        return response()->download($path, 'products.xlsx')->deleteFileAfterSend();
    }

    /** Parse an uploaded sheet; never writes to the catalog. A clean file is kept under a token for apply. */
    public function preview(Request $request, ProductExcel $excel)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']]);
        try {
            $res = $excel->parse($request->file('file')->getRealPath());
        } catch (\Throwable) {
            $res = ['rows' => [], 'errors' => ['Could not read the file as .xlsx']];
        }
        $token = null;
        if (! $res['errors']) {
            $token = (string) Str::uuid();
            Storage::disk('local')->putFileAs('product-imports', $request->file('file'), "$token.xlsx");
        }

        return back()->with('preview', [
            'errors' => $res['errors'], 'token' => $token,
            'sample' => array_slice($res['rows'], 0, 20),
        ] + ($res['errors'] ? ['create' => 0, 'update' => 0] : $excel->counts($res['rows'])));
    }

    /** Re-parses the stored file, so only validated content can ever be written. */
    public function apply(Request $request, ProductExcel $excel)
    {
        $token = $request->validate(['token' => ['required', 'uuid']])['token'];
        $file = "product-imports/$token.xlsx";
        abort_unless(Storage::disk('local')->exists($file), 422);
        $res = $excel->parse(Storage::disk('local')->path($file));
        if ($res['errors']) {
            return back()->withErrors(['token' => implode('; ', array_slice($res['errors'], 0, 5))]);
        }
        $excel->apply($res['rows'], $request->user());
        Storage::disk('local')->delete($file);

        return redirect()->route('products.import')->with('success', 'Import applied.');
    }

    public function storeImages(Request $request, Product $product)
    {
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
        ]);
        $pos = (int) ProductImage::where('product_id', $product->id)->max('position');
        foreach ($data['images'] as $file) {
            ProductImage::create([
                'product_id' => $product->id, 'product_variant_id' => $data['product_variant_id'] ?? null,
                'path' => $file->store('products', 'public'), 'position' => ++$pos,
            ]);
        }

        return back()->with('success', 'Images uploaded.');
    }

    public function destroyImage(Product $product, ProductImage $image)
    {
        abort_unless($image->product_id === $product->id, 404);
        Storage::disk('public')->delete($image->path);
        $image->delete();

        return back();
    }
}
