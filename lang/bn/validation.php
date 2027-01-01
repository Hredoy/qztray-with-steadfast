<?php

// Only the rules the shop's own forms use; anything else falls back to English.
return [
    'array' => ':attribute সঠিক নয়।',
    'between' => ['numeric' => ':attribute :min থেকে :max এর মধ্যে হতে হবে।'],
    'boolean' => ':attribute সঠিক নয়।',
    'confirmed' => ':attribute দুই জায়গায় মিলছে না।',
    'current_password' => 'পাসওয়ার্ডটি ঠিক নয়।',
    'dimensions' => ':attribute-এর মাপ অনেক বড়।',
    'distinct' => ':attribute একাধিকবার দেওয়া হয়েছে।',
    'image' => ':attribute অবশ্যই ছবি হতে হবে।',
    'in' => 'বাছাই করা :attribute সঠিক নয়।',
    'integer' => ':attribute পূর্ণ সংখ্যা হতে হবে।',
    'max' => [
        'array' => ':attribute-এ :max টির বেশি দেওয়া যাবে না।',
        'file' => ':attribute :max কিলোবাইটের বেশি হতে পারবে না।',
        'numeric' => ':attribute :max এর বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
    ],
    'mimes' => ':attribute অবশ্যই :values ধরনের ফাইল হতে হবে।',
    'min' => [
        'array' => ':attribute-এ অন্তত :min টি দিতে হবে।',
        'numeric' => ':attribute অন্তত :min হতে হবে।',
        'string' => ':attribute অন্তত :min অক্ষরের হতে হবে।',
    ],
    'required' => ':attribute দিন।',
    'string' => ':attribute লেখা হতে হবে।',
    'uploaded' => ':attribute আপলোড করা যায়নি।',
    'uuid' => ':attribute সঠিক নয়।',

    'attributes' => [
        'name' => 'নাম',
        'phone' => 'ফোন নম্বর',
        'password' => 'পাসওয়ার্ড',
        'current_password' => 'বর্তমান পাসওয়ার্ড',
        'address' => 'ঠিকানা',
        'thana' => 'থানা',
        'district' => 'জেলা',
        'zone' => 'ডেলিভারি এলাকা',
        'payment_method' => 'পেমেন্ট মাধ্যম',
        'screenshot' => 'স্ক্রিনশট',
        'avatar' => 'ছবি',
        'trx_id' => 'ট্রানজেকশন আইডি',
        'sender' => 'যে নম্বর থেকে পাঠিয়েছেন',
        'coupon' => 'কুপন',
        'link' => 'অর্ডার লিংক',
    ],
];
