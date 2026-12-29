<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Erp\ShopPages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Drag-and-drop editor for the public shop. */
class ShopEditorController extends Controller
{
    private const TYPES = ['banner', 'categories', 'category_rows', 'products', 'text', 'image'];

    public function edit(Request $request)
    {
        $data = ['site' => ShopPages::get(), 'categories' => Category::orderBy('name')->get(['id', 'name'])];

        return $request->is('api/*') ? response()->json($data) : Inertia::render('settings/ShopEditor', $data);
    }

    public function update(Request $request)
    {
        // Shop visitors follow these, so nothing but a path on this site or an https address.
        $link = ['nullable', 'string', 'max:500', 'regex:~^(/(?![/\\\\])|https://)~'];
        $image = ['nullable', 'string', 'max:300', 'regex:~^/(banners|logo|storage/shop)/[\w.-]+$~'];
        $rules = [
            'color' => ['required', 'regex:/^#[0-9a-f]{6}$/i', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && 1.05 / (self::luminance($value) + 0.05) < 4.5) {
                    $fail(__('Choose a darker colour, so white text on it can be read.'));
                }
            }],
            'logo' => $image,
            'pages' => ['present', 'array', 'max:20'],
            'pages.*.slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', 'distinct'],
            'pages.*.title' => ['required', 'string', 'max:80'],
            'pages.*.title_bn' => ['nullable', 'string', 'max:80'],
        ];
        foreach (['home', ...ShopPages::ZONES, 'pages.*.blocks'] as $at) {
            $rules += [
                $at => ['present', 'array', 'max:30'],
                "$at.*.type" => ['required', Rule::in(self::TYPES)],
                "$at.*.hidden" => ['nullable', 'boolean'],
                "$at.*.below" => ['nullable', 'boolean'],
                "$at.*.title" => ['nullable', 'string', 'max:120'],
                "$at.*.title_bn" => ['nullable', 'string', 'max:120'],
                "$at.*.body" => ['nullable', 'string', 'max:3000'],
                "$at.*.body_bn" => ['nullable', 'string', 'max:3000'],
                "$at.*.button" => ['nullable', 'string', 'max:40'],
                "$at.*.button_bn" => ['nullable', 'string', 'max:40'],
                "$at.*.link" => $link,
                "$at.*.alt" => ['nullable', 'string', 'max:150'],
                "$at.*.image" => $image,
                "$at.*.category" => ['nullable', 'integer'],
                "$at.*.limit" => ['nullable', 'integer', 'between:1,24'],
                "$at.*.slides" => ['nullable', 'array', 'max:8'],
                "$at.*.slides.*.image" => ['required', ...array_slice($image, 1)],
                "$at.*.slides.*.link" => $link,
                "$at.*.slides.*.alt" => ['nullable', 'string', 'max:150'],
            ];
        }
        ShopPages::save($request->validate($rules));

        return $request->is('api/*') ? response()->json(['message' => 'Saved.']) : back();
    }

    public function upload(Request $request)
    {
        // No SVG: an uploaded one could carry script.
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:4096']]);

        return response()->json(['url' => '/storage/'.\App\Support\Images::store($request->file('image'), 'shop', max: 2400)]);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $pair) {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
