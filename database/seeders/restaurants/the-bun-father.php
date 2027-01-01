<?php

/**
 * The Bun Father, New Maadi - Degla.
 * Names, prices and location from its Talabat page on 2027-01-01. Prices are the
 * full ones, without Talabat's own offers.
 */

return [
    'slug' => 'the-bun-father',
    'name' => 'The Bun Father',
    'name_ar' => 'ذا بان فازر',
    // Placeholders: Talabat does not show the real ones. Change them in the admin.
    'phone' => '+2000001121948',
    'email' => 'the-bun-father@example.invalid',
    'address' => 'New Maadi - Degla, Cairo',
    'address_ar' => 'المعادي الجديدة - دجلة، القاهرة',
    'lat' => 29.9552116,
    'lng' => 31.2735784,
    'minimum_order' => 90,
    'delivery_time' => '50-70 min',
    'cuisines' => ['Burgers'],

    'sections' => [
        'burgers' => ['name' => 'Burgers', 'name_ar' => 'برجر', 'shared' => true],
        'chicken' => ['name' => 'Chicken', 'name_ar' => 'فراخ', 'shared' => true],
        'deals' => ['name' => 'Deals', 'name_ar' => 'عروض'],
        'sealed' => ['name' => 'Son Of A Bun Sealed Burger', 'name_ar' => 'برجر ابن بون المختوم'],
        'sweet' => ['name' => 'Desserts', 'name_ar' => 'حلويات', 'shared' => true],
        'starters' => ['name' => 'The Kick Off', 'name_ar' => 'الانطلاقة'],
        'seafood' => ['name' => 'Seafood', 'name_ar' => 'مأكولات بحرية', 'shared' => true],
        'drinks' => ['name' => 'Beverages', 'name_ar' => 'مشروبات', 'shared' => true],
        'sauces' => ['name' => 'Sauces', 'name_ar' => 'صلصات'],
    ],

    'items' => [
        ['section' => 'burgers', 'name' => 'The Made Man', 'name_ar' => 'ذا ميد مان', 'price' => 220, 'about' => '120 g beef patty with cheese and pickled ketchup.', 'about_ar' => 'قطعة لحم بقري ١٢٠ جم مع جبنة وكاتشب بالمخلل.'],
        ['section' => 'burgers', 'name' => 'The Don', 'name_ar' => 'ذا دون', 'price' => 330, 'about' => '120 g balady beef patty with the house secret recipe.', 'about_ar' => 'قطعة لحم بلدي ١٢٠ جم بوصفة المطعم السرية.'],
        ['section' => 'burgers', 'name' => 'The Consigliere', 'name_ar' => 'الكونسيلييري', 'price' => 360, 'about' => '120 g balady beef with grilled mushrooms and caramelized onions.', 'about_ar' => 'لحم بلدي ١٢٠ جم مع مشروم مشوي وبصل مكرمل.'],
        ['section' => 'burgers', 'name' => 'The Loose Cannon', 'name_ar' => 'ذا لوس كانون', 'price' => 460, 'about' => '120 g balady beef with truffle cream and blue cheese.', 'about_ar' => 'لحم بلدي ١٢٠ جم مع كريمة الترافل والجبنة الزرقاء.'],

        ['section' => 'chicken', 'name' => 'Don Pollo', 'name_ar' => 'دون بولو', 'price' => 290, 'about' => 'Spiced fried chicken breast, golden and crispy.', 'about_ar' => 'صدر دجاج مقلي متبل، ذهبي ومقرمش.'],

        ['section' => 'deals', 'name' => 'The Made Man Value Meal', 'name_ar' => 'وجبة الرجل المحترم القيمة', 'price' => 355, 'about' => 'The Made Man burger with fries and a drink.', 'about_ar' => 'برجر ذا ميد مان مع بطاطس ومشروب.'],
        ['section' => 'deals', 'name' => "The Don's Value Meal", 'name_ar' => 'وجبة الدون الموفرة', 'price' => 400, 'about' => 'The Don burger with fries and a drink.', 'about_ar' => 'برجر ذا دون مع بطاطس ومشروب.'],
        ['section' => 'deals', 'name' => 'The Mafia Gathering', 'name_ar' => 'تجمع المافيا', 'price' => 1300, 'about' => 'The Don, The Consigliere and Don Pollo with 6 tenders, 3 fries and 3 drinks.', 'about_ar' => 'ذا دون والكونسيلييري ودون بولو مع ٦ قطع تندرز و٣ بطاطس و٣ مشروبات.'],
        ['section' => 'deals', 'name' => 'The Family Business', 'name_ar' => 'ذا فاميلي بزنس', 'price' => 770, 'about' => 'The Made Man and The Consigliere with 2 fries, 2 Pepsi and a Sweet Heist.', 'about_ar' => 'ذا ميد مان والكونسيلييري مع ٢ بطاطس و٢ بيبسي وذا سويت هايست.'],

        ['section' => 'sealed', 'name' => "The Don's son", 'name_ar' => 'ابن الدون', 'price' => 175, 'about' => 'Sealed burger with the house secret recipe.', 'about_ar' => 'برجر مختوم بوصفة المطعم السرية.'],
        ['section' => 'sealed', 'name' => "The Loose Cannon's son", 'name_ar' => 'ابن المدفع الفالت', 'price' => 200, 'about' => 'Sealed burger with truffle, blue cheese, cream and cheddar.', 'about_ar' => 'برجر مختوم بالترافل والجبنة الزرقاء والكريمة والشيدر.'],
        ['section' => 'sealed', 'name' => "The Consigliere's son", 'name_ar' => 'ابن المستشار', 'price' => 175, 'about' => 'Sealed burger with creamy mushrooms and caramelized onions.', 'about_ar' => 'برجر مختوم بالمشروم والكريمة والبصل المكرمل.'],
        ['section' => 'sealed', 'name' => "The Made Man's son", 'name_ar' => 'ابن الرجل المتنفذ', 'price' => 155, 'about' => 'Sealed burger with one smashed patty and melted cheese.', 'about_ar' => 'برجر مختوم بقطعة لحم سماش واحدة وجبنة سايحة.'],

        ['section' => 'sweet', 'name' => 'The Sweet Heist', 'name_ar' => 'ذا سويت هايست', 'price' => 169, 'veg' => 1, 'about' => 'Sealed sweet bun with the filling you choose.', 'about_ar' => 'خبز حلو مختوم بالحشوة اللي تختارها.', 'choices' => [
            ['name' => 'Filling', 'type' => 'single', 'min' => 0, 'max' => 0, 'required' => 'on', 'values' => [
                ['label' => 'Hazelnut chocolate', 'optionPrice' => '0'],
                ['label' => 'Peanut butter & jam', 'optionPrice' => '0'],
            ]],
        ]],

        ['section' => 'starters', 'name' => 'Capo Chicken Wings', 'name_ar' => 'أجنحة دجاج كابو', 'price' => 260, 'about' => 'Crispy chicken wings glazed in sauce.', 'about_ar' => 'أجنحة دجاج مقرمشة مغطاة بالصوص.'],
        ['section' => 'starters', 'name' => 'Meltfather Fries', 'name_ar' => 'بطاطس ميلت فاذر', 'price' => 180, 'veg' => 1, 'about' => 'Crispy fries covered in cheese sauce.', 'about_ar' => 'بطاطس مقرمشة مغطاة بصوص الجبنة.'],
        ['section' => 'starters', 'name' => 'Cup', 'name_ar' => 'كوب', 'price' => 50, 'about' => 'Red plastic combo cup.', 'about_ar' => 'كوب كومبو بلاستيك أحمر.'],
        ['section' => 'starters', 'name' => 'French Fries', 'name_ar' => 'بطاطس محمرة', 'price' => 80, 'veg' => 1, 'about' => 'Crispy fries with a little salt.', 'about_ar' => 'بطاطس مقرمشة برشة ملح.'],
        ['section' => 'starters', 'name' => 'The Cleaners', 'name_ar' => 'ذا كلينرز', 'price' => 180, 'about' => 'Crispy fried chicken tenders.', 'about_ar' => 'تندرز دجاج مقلية ومقرمشة.'],
        ['section' => 'starters', 'name' => 'The Overkill', 'name_ar' => 'ذي أوفر كيل', 'price' => 260, 'about' => 'Fries loaded with melted cheese and a 120 g burger patty.', 'about_ar' => 'بطاطس بالجبنة السايحة وقطعة برجر ١٢٠ جم.'],
        ['section' => 'starters', 'name' => 'Full Package Meal', 'name_ar' => 'وجبة باقة كاملة', 'price' => 300, 'about' => 'Chicken strips, onion rings and mozzarella sticks.', 'about_ar' => 'ستربس دجاج وحلقات بصل وأصابع موتزاريلا.'],

        ['section' => 'seafood', 'name' => 'Shrimp Boss', 'name_ar' => 'جمبري بوس', 'price' => 300, 'about' => 'Minced shrimp burger sandwich.', 'about_ar' => 'ساندوتش برجر جمبري مفروم.'],
        ['section' => 'seafood', 'name' => 'Don Pesce', 'name_ar' => 'دون بيشي', 'price' => 200, 'about' => 'Crispy fried fish fillet sandwich.', 'about_ar' => 'ساندوتش فيليه سمك مقلي ومقرمش.'],

        ['section' => 'drinks', 'name' => 'Soft Drink', 'name_ar' => 'مشروب غازي', 'price' => 40, 'veg' => 1, 'about' => 'Chilled soft drink.', 'about_ar' => 'مشروب غازي مثلج.'],

        ['section' => 'sauces', 'name' => 'Sweet Chilli Sauce', 'name_ar' => 'صوص سويت شيلي', 'price' => 40, 'veg' => 1, 'about' => 'Sweet with a little heat.', 'about_ar' => 'حلو مع لمسة حارة.'],
        ['section' => 'sauces', 'name' => 'Cheese Sauce', 'name_ar' => 'صوص جبنة', 'price' => 50, 'veg' => 1, 'about' => 'Creamy cheese dip.', 'about_ar' => 'صوص جبنة كريمي.'],
        ['section' => 'sauces', 'name' => 'Honey Mustard Sauce', 'name_ar' => 'صوص مستردة بالعسل', 'price' => 40, 'veg' => 1, 'about' => 'Mustard with honey.', 'about_ar' => 'مستردة مع العسل.'],
        ['section' => 'sauces', 'name' => 'Mustard', 'name_ar' => 'مستردة', 'price' => 30, 'veg' => 1, 'about' => 'Classic mustard.', 'about_ar' => 'مستردة كلاسيك.'],
        ['section' => 'sauces', 'name' => 'Ketchup', 'name_ar' => 'كاتشب', 'price' => 30, 'veg' => 1, 'about' => 'Tomato ketchup.', 'about_ar' => 'كاتشب طماطم.'],
        ['section' => 'sauces', 'name' => 'Mayonnaise', 'name_ar' => 'مايونيز', 'price' => 30, 'veg' => 1, 'about' => 'Creamy mayonnaise.', 'about_ar' => 'مايونيز كريمي.'],
        ['section' => 'sauces', 'name' => 'BBQ Sauce', 'name_ar' => 'صوص باربيكيو', 'price' => 40, 'veg' => 1, 'about' => 'Smoky, sweet homemade barbecue sauce.', 'about_ar' => 'صوص باربيكيو بيتي مدخن وحلو.'],
    ],
];
