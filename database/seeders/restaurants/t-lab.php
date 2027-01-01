<?php

/**
 * T-Lab, Victoria Square, New Maadi.
 * Names, prices and location from its Talabat page on 2027-01-01. Prices are the
 * full ones, without Talabat's own offers. Items Talabat lists twice are here once.
 */

$item = fn (string $section, string $name, string $ar, float $price, string $about, string $aboutAr, int $veg = 1) => [
    'section' => $section, 'name' => $name, 'name_ar' => $ar, 'price' => $price, 'about' => $about, 'about_ar' => $aboutAr, 'veg' => $veg,
];

return [
    'slug' => 't-lab',
    'name' => 'T-Lab',
    'name_ar' => 'تي لاب',
    // Placeholders: Talabat does not show the real ones. Change them in the admin.
    'phone' => '+2000000778873',
    'email' => 't-lab@example.invalid',
    'address' => 'Victoria Square, New Maadi, Cairo',
    'address_ar' => 'ميدان فيكتوريا، المعادي الجديدة، القاهرة',
    'lat' => 29.96436481532804,
    'lng' => 31.27036850304106,
    // Talabat showed neither of these two.
    'minimum_order' => 0,
    'delivery_time' => '30-40 min',
    'cuisines' => ['Coffee & Tea', 'Beverages'],

    'sections' => [
        'milk' => ['name' => 'Boba Milk', 'name_ar' => 'حليب بوبا'],
        'black' => ['name' => 'Black Tea Boba', 'name_ar' => 'شاي بوبا الأسود'],
        'jasmine' => ['name' => 'Jasmine Tea Boba', 'name_ar' => 'شاي ياسمين بوبا'],
        'sparkling' => ['name' => 'Sparkling Boba', 'name_ar' => 'بوبا فوارة'],
        'coffee' => ['name' => 'Coffee Boba', 'name_ar' => 'قهوة بوبا'],
        'creations' => ['name' => 'T-Lab Creations', 'name_ar' => 'ابتكارات تي لاب'],
        'hot' => ['name' => 'House of Coco X T-Lab Hot Chocolate', 'name_ar' => 'شوكولاتة ساخنة هاوس أوف كوكو إكس تي لاب'],
        'spiro' => ['name' => 'Spiro Spathis X T-Lab', 'name_ar' => 'سبيرو سباتس إكس تي لاب'],
        'bundles' => ['name' => 'Bundles', 'name_ar' => 'عروض التوفير'],
        'sandwiches' => ['name' => 'Sandwiches', 'name_ar' => 'ساندويتشات', 'shared' => true],
        'bakery' => ['name' => 'Bakery & Pastries', 'name_ar' => 'مخبوزات وحلويات', 'shared' => true],
    ],

    'items' => [
        $item('milk', 'Sago Crème Caramel', 'كريم كراميل ساغو', 180, 'Crème caramel milk with sago pearls.', 'حليب كريم كراميل مع لؤلؤ الساغو.'),
        $item('milk', 'Strawberry Coconut', 'فراولة جوز الهند', 180, 'Strawberry and coconut milk with boba.', 'حليب بالفراولة وجوز الهند مع بوبا.'),
        $item('milk', 'Chocolate Milk Boba', 'بوبا حليب الشوكولاتة', 180, 'Chocolate milk with boba.', 'حليب شوكولاتة مع بوبا.'),
        $item('milk', 'Caramel Milk Boba', 'بوبا حليب الكراميل', 180, 'Caramel milk with boba.', 'حليب كراميل مع بوبا.'),
        $item('milk', 'Blueberry Milk Boba', 'بوبا حليب التوت الأزرق', 180, 'Blueberry milk with boba.', 'حليب توت أزرق مع بوبا.'),
        $item('milk', 'Taro', 'تارو', 180, 'Taro milk with boba.', 'حليب التارو مع بوبا.'),
        $item('milk', 'Mixed Berry Milk', 'مزيج التوت والحليب', 180, 'Mixed berry milk with boba.', 'حليب بالتوت المشكل مع بوبا.'),
        $item('milk', 'Mango Coconut', 'مانجو كوكونت', 180, 'Mango and coconut with boba and sago.', 'مانجو وجوز هند مع بوبا وساغو.'),
        $item('milk', 'Matcha', 'ماتشا', 200, 'Matcha with boba.', 'ماتشا مع بوبا.'),

        $item('black', 'Peach Tea', 'شاي الخوخ', 180, 'Black peach tea with boba.', 'شاي أسود بالخوخ مع بوبا.'),
        $item('black', 'Milk tea', 'شاي بالحليب', 225, 'Creamy black milk tea with tapioca pearls.', 'شاي أسود كريمي بالحليب مع لؤلؤ التابيوكا.'),
        $item('black', 'Iced Karak Tea', 'شاي كرك مثلج', 180, 'Iced karak with boba.', 'كرك مثلج مع بوبا.'),
        $item('black', 'T-Lab Milk Tea', 'شاي حليب تي لاب', 180, 'The classic milk tea with boba.', 'شاي الحليب الكلاسيك مع بوبا.'),
        $item('black', 'Coconut Milk Tea', 'شاي بالحليب جوز الهند', 180, 'Coconut milk tea with boba.', 'شاي بحليب جوز الهند مع بوبا.'),

        $item('jasmine', 'Jasmine Tea with Blackberry and Boba', 'شاي الياسمين بالتوت الأسود مع بوبا', 180, 'Blackberry jasmine tea with boba and sago.', 'شاي ياسمين بالتوت الأسود مع بوبا وساغو.'),
        $item('jasmine', 'Mixed Berry Jasmine Tea', 'شاي الياسمين بالتوت المشكل', 180, 'Mixed berry jasmine tea with boba and sago.', 'شاي ياسمين بالتوت المشكل مع بوبا وساغو.'),
        $item('jasmine', 'Tropical Jasmine Sago', 'ساجو الياسمين الاستوائي', 180, 'Jasmine tea with mango, peach, pineapple and sago.', 'شاي ياسمين بالمانجو والخوخ والأناناس مع ساغو.'),
        $item('jasmine', 'Jasmine Tea with Lemon and Mint', 'شاي الياسمين بالليمون والنعناع', 180, 'Lemon mint jasmine tea with boba and sago.', 'شاي ياسمين بالليمون والنعناع مع بوبا وساغو.'),
        $item('jasmine', 'Passion Fruit Jasmine Boba Tea', 'شاي بوبا الباشن فروت والياسمين', 180, 'Passion fruit jasmine tea with boba and sago.', 'شاي ياسمين بالباشن فروت مع بوبا وساغو.'),
        $item('jasmine', 'Pineapple Jasmine Tea with Boba', 'شاي الأناناس بالياسمين مع بوبا', 180, 'Pineapple jasmine tea with boba and sago.', 'شاي ياسمين بالأناناس مع بوبا وساغو.'),

        $item('sparkling', 'Pineapple Sparkling', 'أناناس سباركلينج', 180, 'Pineapple soda with boba.', 'صودا أناناس مع بوبا.'),
        $item('sparkling', 'Blue Passion Sparkling Sago', 'بلو باشون سباركلينج ساجو', 180, 'Passion fruit, lemon mint and blue curaçao flavour with sago. No boba.', 'باشن فروت وليمون نعناع ونكهة بلو كوراساو مع ساغو. بدون بوبا.'),
        $item('sparkling', 'Mix Berry Sparkling', 'ميكس بيري سباركلينج', 180, 'Mixed berry soda with boba.', 'صودا توت مشكل مع بوبا.'),
        $item('sparkling', 'Fizzy Tropical Sago', 'ساجو استوائية فوارة', 180, 'Sparkling pineapple, peach and mango with sago. No boba.', 'أناناس وخوخ ومانجو فوار مع ساغو. بدون بوبا.'),
        $item('sparkling', 'Jelly Cola Sparkling Boba', 'جيلي كولا سباركلينج بوبا', 180, 'Jelly cola soda with boba.', 'صودا جيلي كولا مع بوبا.'),
        $item('sparkling', 'Sparkling Blueberry Boba', 'بوبا التوت الأزرق الفوار', 180, 'Blueberry soda with boba.', 'صودا توت أزرق مع بوبا.'),
        $item('sparkling', 'Blackberry Sparkling Boba', 'بلاك بيري سباركلينج بوبا', 180, 'Iced blackberry soda with boba.', 'صودا توت أسود مثلجة مع بوبا.'),
        $item('sparkling', 'Lemon Mint Sparkling Boba', 'ليمون نعناع سباركلينج بوبا', 180, 'Iced lemon mint soda with boba.', 'صودا ليمون نعناع مثلجة مع بوبا.'),
        $item('sparkling', 'Passion Fruit Sparkling Boba', 'باشن فروت سباركلينج بوبا', 180, 'Passion fruit soda with boba.', 'صودا باشن فروت مع بوبا.'),
        $item('sparkling', 'Red Bull Sparkling Boba', 'ريد بول سباركلينج بوبا', 180, 'Red Bull with boba.', 'ريد بول مع بوبا.'),
        $item('sparkling', 'Blueberry Lemon Mint Sparkling', 'توت أزرق ليمون نعناع سباركلينج', 180, 'Blueberry lemon mint soda with boba.', 'صودا توت أزرق وليمون نعناع مع بوبا.'),

        $item('coffee', 'Creme Caramel Sago Latte', 'كريم كراميل لاتيه ساغو', 180, 'Crème caramel latte with sago pearls.', 'لاتيه كريم كراميل مع لؤلؤ الساغو.'),
        $item('coffee', 'Iced Mocha Boba', 'آيس موكا بوبا', 180, 'Iced mocha with boba.', 'موكا مثلجة مع بوبا.'),
        $item('coffee', 'Ice Latte Boba', 'آيس لاتيه بوبا', 180, 'Iced latte with boba.', 'لاتيه مثلج مع بوبا.'),
        $item('coffee', 'Iced Caramel Latte Boba', 'آيسد كراميل لاتيه بوبا', 180, 'Iced caramel latte with boba.', 'لاتيه كراميل مثلج مع بوبا.'),
        $item('coffee', 'Iced Spanish Latte', 'سبانيش لاتيه مثلج', 180, 'Iced Spanish latte with boba.', 'سبانيش لاتيه مثلج مع بوبا.'),

        $item('creations', 'T-Lab Mix', 'تي-لاب مكس', 180, 'Pineapple smoothie with strawberry and soda.', 'سموذي أناناس مع فراولة وصودا.'),
        $item('creations', 'Mixed Berry Smoothie', 'سموذي التوت المشكل', 180, 'Mixed berry smoothie with boba.', 'سموذي توت مشكل مع بوبا.'),
        $item('creations', 'Strawberry and Mango Smoothie', 'سموذي الفراولة والمانجو', 180, 'Strawberry mango smoothie with boba.', 'سموذي فراولة ومانجو مع بوبا.'),
        $item('creations', 'Pina Colada Smoothie', 'سموذي بينا كولادا', 180, 'Piña colada smoothie with boba.', 'سموذي بينا كولادا مع بوبا.'),

        $item('hot', 'Purple Cloud', 'كلاود أرجوانية', 250, 'Smooth purple hot chocolate.', 'شوكولاتة ساخنة بنفسجية ناعمة.'),
        $item('hot', 'Bounty', 'باونتي', 250, 'Hot chocolate with coconut.', 'شوكولاتة ساخنة بجوز الهند.'),
        $item('hot', 'Cloudy Chocolate', 'شوكولاتة كلاودي', 250, 'Rich, velvety hot chocolate.', 'شوكولاتة ساخنة غنية وناعمة.'),
        $item('hot', 'Blueberry Chocolate', 'شوكولاتة التوت الأزرق', 250, 'Hot chocolate with blueberry.', 'شوكولاتة ساخنة بالتوت الأزرق.'),

        $item('spiro', 'Fruity Kazoza Pink Cocktail', 'كوكتيل كازوزا الوردي الفاكهي', 205, 'Spiro Spathis strawberry cheesecake soda with boba and strawberry syrup.', 'صودا سبيرو سباتس فراولة تشيز كيك مع بوبا وشراب الفراولة.'),
        $item('spiro', 'Kazoza Fruits Pink Peach', 'كازوزا فواكه خوخ وردي', 205, 'Spiro Spathis strawberry cheesecake soda with strawberry sauce and popping boba.', 'صودا سبيرو سباتس فراولة تشيز كيك مع صوص الفراولة وبوبا.'),

        $item('bundles', 'Mini Cookies With small drink', 'كوكيز صغيرة مع مشروب صغير', 235, 'Mini cookies and a small drink.', 'ميني كوكيز مع مشروب صغير.'),
        $item('bundles', 'Sandwich Arabian Halloumi with a drink', 'ساندويتش حلوم عربي مع مشروب', 340, 'Grilled halloumi sandwich and a drink.', 'ساندويتش حلوم مشوي مع مشروب.'),
        $item('bundles', 'Sandwich Grilled Chicken with a drink', 'ساندويتش دجاج مشوي مع مشروب', 365, 'Grilled chicken sandwich and a drink.', 'ساندويتش دجاج مشوي مع مشروب.', 0),
        $item('bundles', 'Tuna Sandwich with a drink', 'ساندويتش تونة مع مشروب', 350, 'Tuna sandwich and a drink.', 'ساندويتش تونة مع مشروب.', 0),
        $item('bundles', "Sandwich Turkey Cheese Za'atar with a drink", 'ساندويتش تركي بالجبنة والزعتر مع مشروب', 325, "Turkey, cheese and za'atar sandwich and a drink.", 'ساندويتش تركي وجبنة وزعتر مع مشروب.', 0),
        $item('bundles', 'T-Lab Small and Large', 'تي-لاب صغير وكبير', 500, 'One small and one large drink.', 'مشروب صغير ومشروب كبير.'),
        $item('bundles', 'Yarly Sip', 'يارلي سيب', 450, 'One small drink and one can.', 'مشروب صغير وعلبة.'),
        $item('bundles', 'Trio Party', 'تريو بارتي', 706, 'One small drink and 2 cans.', 'مشروب صغير وعلبتين.'),
        $item('bundles', 'Yarly Double Sip', 'يارلي سيب المزدوج', 913, '2 small drinks and 2 cans.', 'مشروبين صغيرين وعلبتين.'),
        $item('bundles', 'Mini Party', 'ميني بارتي', 850, '4 mini drinks.', '٤ مشروبات ميني.'),
        $item('bundles', 'Cans Party', 'حفلة علب', 988, '4 canned drinks.', '٤ مشروبات علب.'),
        $item('bundles', 'Spiro Spathis X T-Lab bundle', 'سبيرو سباتس X تي-لاب عرض', 395, 'Spiro Spathis strawberry cheesecake drinks with popping boba.', 'مشروبات سبيرو سباتس فراولة تشيز كيك مع بوبا.'),

        $item('sandwiches', "Turkey Cheese Za'atar Sandwich", 'ساندويتش تركي جبنة زعتر', 185, "Turkey and cheddar with lettuce, pickles and mayo in za'atar bread.", 'تركي وشيدر مع خس ومخلل ومايونيز في خبز بالزعتر.', 0),
        $item('sandwiches', 'Tuna Sandwich', 'ساندويتش تونة', 200, 'Tuna with rocca, pickles and sauce.', 'تونة مع جرجير ومخلل وصوص.', 0),
        $item('sandwiches', 'Grilled Chicken', 'دجاج مشوي', 210, 'Grilled chicken with roasted tomato, lettuce, pickles and mayo.', 'دجاج مشوي مع طماطم محمصة وخس ومخلل ومايونيز.', 0),
        $item('sandwiches', 'Arabian Halloumi', 'حلوم عربي', 180, 'Grilled halloumi with roasted tomato, olive spread and mint.', 'حلوم مشوي مع طماطم محمصة ودهن الزيتون والنعناع.'),

        $item('bakery', 'Brookies', 'بروكيز', 80, '3 pieces, half brownie and half cookie.', '٣ قطع، نص براوني ونص كوكيز.'),
        $item('bakery', 'Cookies', 'كوكيز', 110, '8 small crunchy cookies.', '٨ قطع كوكيز صغيرة مقرمشة.'),
        $item('bakery', 'Twix', 'تويكس', 85, '3 blondie pieces with Twix.', '٣ قطع بلوندي بالتويكس.'),
    ],
];
