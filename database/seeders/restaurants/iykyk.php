<?php

/**
 * IYKYK (If You Know You Know), The White Yard, Maadi.
 * Menu, prices and phone from the MENU highlight of instagram.com/iykyk.eg, location
 * from Google Maps, on 2027-01-01. Its prices include 14% VAT.
 * Left out: the Gym Bowl, posted on 2026-12-31 without a price.
 */

$group = fn (string $name, string $type, bool $required, int $min, int $max, array $options) => [
    'name' => $name, 'type' => $type, 'min' => $min, 'max' => $max, 'required' => $required ? 'on' : 'off',
    'values' => array_map(fn ($label, $price) => ['label' => $label, 'optionPrice' => (string) $price], array_keys($options), $options),
];
$extras = $group('Extras', 'multi', false, 0, 3, ['Extra chicken piece' => 30, 'Extra base sauce' => 30, 'Extra veggies' => 25]);

return [
    'slug' => 'iykyk',
    'name' => 'IYKYK',
    'name_ar' => 'IYKYK',
    'phone' => '+201027527463',
    // Placeholder: change it in the admin.
    'email' => 'iykyk@example.invalid',
    'address' => 'The White Yard, Victoria Square, Maadi, Cairo',
    'address_ar' => 'ذا وايت يارد، ميدان فيكتوريا، المعادي، القاهرة',
    'lat' => 29.9643148,
    'lng' => 31.2703622,
    // Not on its Instagram.
    'minimum_order' => 0,
    'delivery_time' => '30-40 min',
    'cuisines' => ['Healthy', 'Chicken'],

    'sections' => [
        'make' => ['name' => 'Make Your Bowl', 'name_ar' => 'اعمل البول بتاعك'],
        'signature' => ['name' => 'Signature Bowls', 'name_ar' => 'سيجنتشر بولز'],
        'sides' => ['name' => 'Fries & Combo', 'name_ar' => 'بطاطس وكومبو'],
        'drinks' => ['name' => 'Beverages', 'name_ar' => 'مشروبات', 'shared' => true],
    ],

    'items' => [
        ['section' => 'make', 'name' => 'You Know You Know Bowl', 'name_ar' => 'يو نو يو نو بول', 'price' => 290,
            'about' => '3 pieces of chicken in one flavour, with a base, a sauce and 5 toppings you choose.',
            'about_ar' => '٣ قطع دجاج بنكهة واحدة مع قاعدة وصوص و٥ إضافات من اختيارك.',
            'choices' => [
                $group('Base', 'single', true, 0, 0, ['Rice' => 0, 'Lettuce' => 0]),
                $group('Chicken flavour', 'single', true, 0, 0, ['Hot Honey' => 0, 'Arabian' => 0, 'Peri Peri' => 0, 'Lemon Herb' => 0]),
                $group('Base sauce', 'single', true, 0, 0, ['Honey Mustard' => 0, 'White Sauce' => 0, 'Sweet Spicy' => 0]),
                $group('Veggie toppings (up to 5)', 'multi', true, 1, 5, [
                    'Cucumber' => 0, 'Colored Bell Peppers' => 0, 'Roasted Bread' => 0, 'Hummus' => 0, 'Green Olives' => 0, 'Sweet Corn' => 0,
                    'Jalapeno' => 0, 'Red Beans' => 0, 'Lettuce' => 0, 'Pico de gallo' => 0, 'Mix Cheese' => 10,
                ]),
                $extras,
            ]],

        ['section' => 'signature', 'name' => 'Arabian Bowl', 'name_ar' => 'أرابيان بول', 'price' => 290,
            'about' => '3 pieces of Arabian chicken with pico de gallo, toast, hummus, cucumber, olives and white sauce.',
            'about_ar' => '٣ قطع دجاج أرابيان مع بيكو دي جالو وتوست وحمص وخيار وزيتون ووايت صوص.', 'choices' => [$extras]],
        ['section' => 'signature', 'name' => 'Mexican Bowl', 'name_ar' => 'مكسيكان بول', 'price' => 290,
            'about' => '3 pieces of peri peri chicken with red beans, jalapeño, corn, bell peppers, pico de gallo and sweet spicy sauce.',
            'about_ar' => '٣ قطع دجاج بيري بيري مع فاصوليا حمراء وهالبينو وذرة وفلفل ألوان وبيكو دي جالو وصوص حلو حار.', 'choices' => [$extras]],
        ['section' => 'signature', 'name' => 'Zesty Bowl', 'name_ar' => 'زيستي بول', 'price' => 290,
            'about' => '3 pieces of lemon herb chicken with pickles, pico de gallo, olives, lettuce, bell peppers and honey mustard sauce.',
            'about_ar' => '٣ قطع دجاج بالليمون والأعشاب مع مخلل وبيكو دي جالو وزيتون وخس وفلفل ألوان وصوص هاني ماسترد.', 'choices' => [$extras]],

        ['section' => 'sides', 'name' => 'Air Fried Seasoned Fries', 'name_ar' => 'بطاطس متبلة بالإير فراير', 'price' => 45, 'veg' => 1, 'about' => 'Seasoned fries, air fried.', 'about_ar' => 'بطاطس متبلة معمولة في الإير فراير.'],
        ['section' => 'sides', 'name' => 'Fries + Soft Drink Combo', 'name_ar' => 'كومبو بطاطس ومشروب غازي', 'price' => 60, 'veg' => 1, 'about' => 'Air fried seasoned fries and a soft drink.', 'about_ar' => 'بطاطس متبلة بالإير فراير مع مشروب غازي.'],
        ['section' => 'drinks', 'name' => 'Soft Drink', 'name_ar' => 'مشروب غازي', 'price' => 30, 'veg' => 1, 'about' => 'Chilled soft drink.', 'about_ar' => 'مشروب غازي مثلج.'],
    ],
];
