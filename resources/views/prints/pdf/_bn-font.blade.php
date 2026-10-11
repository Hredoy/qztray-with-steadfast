@php
    // Drop NotoSansBengali-Regular.ttf (or Kalpurush.ttf) into storage/fonts to get Bengali glyphs in PDFs.
    $bnFont = collect(['NotoSansBengali-Regular.ttf', 'Kalpurush.ttf'])->first(fn ($f) => is_file(storage_path('fonts/'.$f)));
@endphp
@if ($bnFont)
    @font-face { font-family: 'BnPdf'; font-style: normal; font-weight: normal; src: url('{{ storage_path('fonts/'.$bnFont) }}') format('truetype'); }
    body { font-family: 'BnPdf', DejaVu Sans, sans-serif; }
@endif
