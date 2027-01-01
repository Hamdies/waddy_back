<?php

/**
 * Oushi Sushi Bar & Poke, Nile Corniche, Maadi (instagram.com/oushi.sushi).
 * Menu, prices, phone and location from its Google Maps page on 2027-01-01.
 * The Arabic names are our own: no Arabic menu was found. Its poke bowls are not on
 * that menu, so they are missing here.
 */

$item = fn (string $section, string $name, string $ar, float $price, string $about, string $aboutAr, int $veg = 0, array $choices = []) => [
    'section' => $section, 'name' => $name, 'name_ar' => $ar, 'price' => $price, 'about' => $about, 'about_ar' => $aboutAr, 'veg' => $veg, 'choices' => $choices,
];
$pick = fn (string $name, string ...$labels) => [
    'name' => $name, 'type' => 'single', 'min' => 0, 'max' => 0, 'required' => 'on',
    'values' => array_map(fn ($label) => ['label' => $label, 'optionPrice' => '0'], $labels),
];

return [
    'slug' => 'oushi-sushi',
    'name' => 'Oushi Sushi Bar & Poke',
    'name_ar' => 'أوشي سوشي بار آند بوكي',
    'phone' => '+201500077701',
    // Placeholder: change it in the admin.
    'email' => 'oushi-sushi@example.invalid',
    'address' => 'Blue Nile Boat, Nile Corniche, Maadi, Cairo',
    'address_ar' => 'مركب بلو نايل، كورنيش النيل، المعادي، القاهرة',
    'lat' => 29.9565414,
    'lng' => 31.2507253,
    // Not listed anywhere.
    'minimum_order' => 0,
    'delivery_time' => '30-40 min',
    'cuisines' => ['Sushi', 'Japanese'],

    'sections' => [
        'combos' => ['name' => 'Oushi Sushi Set Combos', 'name_ar' => 'كومبو أوشي سوشي'],
        'signature' => ['name' => 'Signature Rolls', 'name_ar' => 'سيجنتشر رولز'],
        'fusion' => ['name' => 'Fusion Rolls', 'name_ar' => 'فيوجن رولز'],
        'burgers' => ['name' => 'Oushi Burgers', 'name_ar' => 'أوشي برجر'],
        'ura' => ['name' => 'Ura Maki', 'name_ar' => 'أورا ماكي'],
        'hotura' => ['name' => 'Hot Ura Maki', 'name_ar' => 'هوت أورا ماكي'],
        'hoso' => ['name' => 'Hoso Maki', 'name_ar' => 'هوسو ماكي'],
        'friedhoso' => ['name' => 'Fried Hoso 6 Pieces', 'name_ar' => 'هوسو مقلي ٦ قطع'],
        'nigiri' => ['name' => 'Nigiri', 'name_ar' => 'نيجيري'],
        'sashimi' => ['name' => 'Sashimi', 'name_ar' => 'ساشيمي'],
        'gunkan' => ['name' => 'Gunkan', 'name_ar' => 'جونكان'],
        'temaki' => ['name' => 'Temaki Per Piece', 'name_ar' => 'تيماكي بالقطعة'],
        'oshi' => ['name' => 'Oshi Sushi', 'name_ar' => 'أوشي سوشي'],
        'boats' => ['name' => 'Party Boats', 'name_ar' => 'بارتي بوت'],
        'sauces' => ['name' => 'Extra Sauces', 'name_ar' => 'صوصات إضافية'],
    ],

    'items' => [
        $item('combos', 'Combo 12 (Set 1)', 'كومبو ١٢ (سيت ١)', 999, '12 pcs: 4 crunchy shrimp tempura, 4 Philadelphia, 4 Oushi crispy. Fixed set, no changes.', '١٢ قطعة: ٤ كرانشي شريمب تمبورا، ٤ فيلادلفيا، ٤ أوشي كريسبي. سيت ثابت بدون تغيير.'),
        $item('combos', 'Combo 12 (Set 2)', 'كومبو ١٢ (سيت ٢)', 1099, '12 pcs: 6 hot lemon, 4 Oushi crispy, 1 crab tempura nigiri, 1 shrimp tempura nigiri. Fixed set, no changes.', '١٢ قطعة: ٦ هوت ليمون، ٤ أوشي كريسبي، ١ نيجيري كراب تمبورا، ١ نيجيري شريمب تمبورا. سيت ثابت بدون تغيير.'),
        $item('combos', 'Combo 20 (Set 1)', 'كومبو ٢٠ (سيت ١)', 1500, '20 pcs: 4 each of new style Philadelphia, California, Oushi crispy, Samurai crunch and Oushi spicy. Fixed set, no changes.', '٢٠ قطعة: ٤ من كل من نيو ستايل فيلادلفيا وكاليفورنيا وأوشي كريسبي وساموراي كرانش وأوشي سبايسي. سيت ثابت بدون تغيير.'),
        $item('combos', 'Combo 20 (Set 2)', 'كومبو ٢٠ (سيت ٢)', 1600, '20 pcs: 6 hot lemon, 4 Pink Panther, 4 Dragon, 4 Fire Crab, 1 shrimp nigiri, 1 crab tempura nigiri. Fixed set, no changes.', '٢٠ قطعة: ٦ هوت ليمون، ٤ بينك بانثر، ٤ دراجون، ٤ فاير كراب، ١ نيجيري جمبري، ١ نيجيري كراب تمبورا. سيت ثابت بدون تغيير.'),
        $item('combos', 'Combo 40 (Set 1)', 'كومبو ٤٠ (سيت ١)', 3100, '40 pcs: 6 shrimp hoso, 6 hot lemon, 8 Oushi crispy, and 4 each of hot ura shrimp tempura, California, Philadelphia, Samurai and Pink Panther. Fixed set, no changes.', '٤٠ قطعة: ٦ هوسو جمبري، ٦ هوت ليمون، ٨ أوشي كريسبي، و٤ من كل من هوت أورا شريمب تمبورا وكاليفورنيا وفيلادلفيا وساموراي وبينك بانثر. سيت ثابت بدون تغيير.'),
        $item('combos', 'Combo 40 (Set 2)', 'كومبو ٤٠ (سيت ٢)', 3300, '40 pcs: 6 hot lemon, 6 shrimp hoso, 4 each of hot ura shrimp tempura, Dragon, Philadelphia, Samurai, Oushi golden panko and Pink Panther, 2 shrimp tempura nigiri, 2 crab tempura nigiri. Fixed set, no changes.', '٤٠ قطعة: ٦ هوت ليمون، ٦ هوسو جمبري، ٤ من كل من هوت أورا شريمب تمبورا ودراجون وفيلادلفيا وساموراي وأوشي جولدن بانكو وبينك بانثر، ٢ نيجيري شريمب تمبورا، ٢ نيجيري كراب تمبورا. سيت ثابت بدون تغيير.'),

        $item('signature', 'Crown Crunch', 'كراون كرانش', 390, 'Spring-roll-wrapped roll with the filling you choose and teriyaki.', 'رول ملفوف بعجينة السبرينج رول بالحشوة اللي تختارها وصوص ترياكي.', 0, [$pick('Filling', 'Salmon', 'Crab', 'Shrimp tempura')]),
        $item('signature', 'Tornado Roll 5 Pcs', 'تورنيدو رول ٥ قطع', 490, 'Spicy tuna and shrimp tempura with cream cheese and spicy mayo.', 'تونة حارة وشريمب تمبورا مع كريم تشيز وسبايسي مايو.'),
        $item('signature', 'New Hot Roll', 'نيو هوت رول', 420, 'Shrimp tempura and green onion with glass noodles, teriyaki and lemon mayo.', 'شريمب تمبورا وبصل أخضر مع نودلز زجاجية وترياكي وليمون مايو.'),
        $item('signature', 'Southern Flame', 'ساذرن فليم', 390, 'Crab tempura and avocado under salmon, caviar and spicy mayo.', 'كراب تمبورا وأفوكادو مع سلمون وكافيار وسبايسي مايو.'),
        $item('signature', 'Smoked Bermuda 5 Pcs', 'سموكد برمودا ٥ قطع', 490, 'Shrimp tempura and avocado with smoked salmon, cream cheese and teriyaki.', 'شريمب تمبورا وأفوكادو مع سلمون مدخن وكريم تشيز وترياكي.'),
        $item('signature', 'Fire Crab', 'فاير كراب', 290, 'Crab and cheese with spicy mayo.', 'كراب وجبنة مع سبايسي مايو.'),
        $item('signature', 'Hot Mono 5 Pcs', 'هوت مونو ٥ قطع', 450, 'Salmon, shrimp tempura and cream cheese.', 'سلمون وشريمب تمبورا وكريم تشيز.'),
        $item('signature', 'Hot Dynamite', 'هوت ديناميت', 440, 'Salmon and cheese, topped with more salmon.', 'سلمون وجبنة مغطى بالسلمون.'),
        $item('signature', 'Oushi Golden Panko', 'أوشي جولدن بانكو', 410, 'Salmon, avocado and cheese with caviar, panko, lemon mayo and teriyaki.', 'سلمون وأفوكادو وجبنة مع كافيار وبانكو وليمون مايو وترياكي.'),
        $item('signature', 'Inferno Roll 5 Pcs', 'إنفيرنو رول ٥ قطع', 420, 'Smoked salmon, avocado and bell pepper with spicy mayo.', 'سلمون مدخن وأفوكادو وفلفل ألوان مع سبايسي مايو.'),
        $item('signature', 'Crab Paste Spicy', 'كراب بيست سبايسي', 390, 'Crab and avocado with shrimp paste and spicy mayo.', 'كراب وأفوكادو مع معجون الجمبري وسبايسي مايو.'),
        $item('signature', 'Oushi Delight Roll', 'أوشي ديلايت رول', 490, 'Smoked salmon, caviar, cream cheese and fried shrimp with spicy mayo.', 'سلمون مدخن وكافيار وكريم تشيز وجمبري مقلي مع سبايسي مايو.'),
        $item('signature', 'Crispy Bermuda 5 Pcs', 'كريسبي برمودا ٥ قطع', 450, 'Shrimp tempura, salmon, avocado and cream cheese with crispy rice and teriyaki.', 'شريمب تمبورا وسلمون وأفوكادو وكريم تشيز مع أرز مقرمش وترياكي.'),
        $item('signature', 'Hot Mono Crab Roll 5 Pcs', 'هوت مونو كراب رول ٥ قطع', 360, 'Crab tempura, cream cheese and avocado with teriyaki and sesame.', 'كراب تمبورا وكريم تشيز وأفوكادو مع ترياكي وسمسم.'),
        $item('signature', 'Golden Bermuda 5 Pcs', 'جولدن برمودا ٥ قطع', 460, 'Shrimp, avocado, salmon and cream cheese topped with kunafa and teriyaki.', 'جمبري وأفوكادو وسلمون وكريم تشيز مغطى بالكنافة وترياكي.'),
        $item('signature', 'Shogun Night 6 Pcs', 'شوجن نايت ٦ قطع', 530, 'Crab, salmon and cream cheese with caviar, spicy mayo, lemon mayo and teriyaki.', 'كراب وسلمون وكريم تشيز مع كافيار وسبايسي مايو وليمون مايو وترياكي.'),
        $item('signature', 'Hot Lemon 6 Pcs', 'هوت ليمون ٦ قطع', 470, 'Salmon, crab and cream cheese with spicy mayo and ponzu.', 'سلمون وكراب وكريم تشيز مع سبايسي مايو وبونزو.'),

        $item('fusion', 'Philly Crispy Roll', 'فيلي كريسبي رول', 350, 'Shrimp tempura and avocado in crispy rice with smoked salmon, teriyaki and spicy mayo.', 'شريمب تمبورا وأفوكادو بأرز مقرمش مع سلمون مدخن وترياكي وسبايسي مايو.'),
        $item('fusion', 'Red Dragon Roll', 'ريد دراجون رول', 390, 'Shrimp tempura and avocado topped with tuna and sriracha.', 'شريمب تمبورا وأفوكادو مع تونة وسيراتشا.'),
        $item('fusion', 'California Roll', 'كاليفورنيا رول', 330, 'Crab and avocado with black sesame.', 'كراب وأفوكادو مع سمسم أسود.'),
        $item('fusion', 'Rich Bar Roll', 'ريتش بار رول', 390, 'Shrimp tempura and cream cheese topped with caviar.', 'شريمب تمبورا وكريم تشيز مع كافيار.'),
        $item('fusion', 'Cheetos Ash Roll', 'شيتوس آش رول', 410, 'Salmon, shrimp tempura and avocado with Cheetos crumbs and spicy mayo.', 'سلمون وشريمب تمبورا وأفوكادو مع فتات شيتوس وسبايسي مايو.'),
        $item('fusion', 'Pink Panther', 'بينك بانثر', 360, 'Shrimp tempura and avocado with crab paste, seared salmon, sriracha and sesame sauce.', 'شريمب تمبورا وأفوكادو مع معجون الكراب وسلمون محمر وسيراتشا وصوص السمسم.'),
        $item('fusion', 'Me Bar Roll', 'مي بار رول', 380, 'Crab, avocado and cream cheese with seared salmon, panko and teriyaki.', 'كراب وأفوكادو وكريم تشيز مع سلمون محمر وبانكو وترياكي.'),
        $item('fusion', 'Royal Crispy', 'رويال كريسبي', 390, 'Salmon, crab and avocado with cream cheese, crispy rice and teriyaki.', 'سلمون وكراب وأفوكادو مع كريم تشيز وأرز مقرمش وترياكي.'),
        $item('fusion', 'Tiki Special Roll', 'تيكي سبيشال رول', 360, 'Crab paste and avocado topped with salmon mix, spicy mayo and caviar.', 'معجون كراب وأفوكادو مع خليط السلمون وسبايسي مايو وكافيار.'),
        $item('fusion', 'Mono Mix Roll 5 Pcs', 'مونو ميكس رول ٥ قطع', 390, 'Shrimp tempura, salmon and avocado with teriyaki and sesame.', 'شريمب تمبورا وسلمون وأفوكادو مع ترياكي وسمسم.'),
        $item('fusion', 'Mono Crab Roll 5 Pcs', 'مونو كراب رول ٥ قطع', 280, 'Crab tempura, avocado and cream cheese with teriyaki and sesame.', 'كراب تمبورا وأفوكادو وكريم تشيز مع ترياكي وسمسم.'),
        $item('fusion', 'Dynamite Roll', 'ديناميت رول', 410, 'The filling you choose with cheese or mayo, topped with salmon.', 'الحشوة اللي تختارها مع جبنة أو مايونيز، مغطى بالسلمون.', 0, [$pick('Filling', 'Salmon', 'Tuna', 'Crab', 'Crab tempura', 'Shrimp tempura'), $pick('With', 'Cheese', 'Mayo')]),
        $item('fusion', 'Rainbow Roll', 'رينبو رول', 360, 'Crab tempura topped with tuna and white fish, lemon mayo and spicy mayo.', 'كراب تمبورا مع تونة وسمك أبيض وليمون مايو وسبايسي مايو.'),
        $item('fusion', 'Tuna Spicy', 'تونا سبايسي', 380, 'Crispy vegetables topped with spicy tuna, lemon mayo and green onion.', 'خضار مقرمش مع تونة حارة وليمون مايو وبصل أخضر.'),
        $item('fusion', 'Cheesy Crispy Roll', 'تشيزي كريسبي رول', 340, 'Shrimp tempura and avocado with spicy cream cheese, crispy rice and teriyaki.', 'شريمب تمبورا وأفوكادو مع كريم تشيز حار وأرز مقرمش وترياكي.'),
        $item('fusion', 'Salmon Fire', 'سلمون فاير', 390, 'Avocado and bell pepper topped with salmon mix and spicy mayo.', 'أفوكادو وفلفل ألوان مع خليط السلمون وسبايسي مايو.'),
        $item('fusion', 'Samurai', 'ساموراي', 340, 'Shrimp tempura and avocado with cream cheese and teriyaki.', 'شريمب تمبورا وأفوكادو مع كريم تشيز وترياكي.'),
        $item('fusion', 'Dragon Roll', 'دراجون رول', 410, 'Grilled eel and crab wrapped in avocado, with teriyaki and sesame.', 'إيل مشوي وكراب ملفوف بالأفوكادو مع ترياكي وسمسم.'),
        $item('fusion', 'Philadelphia', 'فيلادلفيا', 470, 'Salmon, cream cheese and avocado topped with smoked salmon and teriyaki.', 'سلمون وكريم تشيز وأفوكادو مع سلمون مدخن وترياكي.'),
        $item('fusion', 'Lava Roll', 'لافا رول', 380, 'Shrimp tempura and avocado with crab, carrot, spicy mayo, teriyaki and crispy rice.', 'شريمب تمبورا وأفوكادو مع كراب وجزر وسبايسي مايو وترياكي وأرز مقرمش.'),
        $item('fusion', 'Mono Tuna Roll 5 Pcs', 'مونو تونا رول ٥ قطع', 470, 'Tuna, avocado and cream cheese with Oushi special sauce.', 'تونة وأفوكادو وكريم تشيز مع صوص أوشي الخاص.'),

        $item('burgers', 'Salmon Burger 2 Halfs', 'سلمون برجر نصين', 650, 'Sushi burger with salmon, crab mix, cheddar, cream cheese and avocado.', 'سوشي برجر بالسلمون وخليط الكراب والشيدر والكريم تشيز والأفوكادو.'),
        $item('burgers', 'Shrimp Burger 2 Halfs', 'شريمب برجر نصين', 600, 'Sushi burger with shrimp, crab mix, cheddar, cream cheese and avocado.', 'سوشي برجر بالجمبري وخليط الكراب والشيدر والكريم تشيز والأفوكادو.'),
        $item('burgers', 'Tuna Burger 2 Halfs', 'تونا برجر نصين', 690, 'Sushi burger with tuna, crab mix, cheddar, cream cheese and avocado.', 'سوشي برجر بالتونة وخليط الكراب والشيدر والكريم تشيز والأفوكادو.'),

        $item('ura', 'Crab Tempura Ura Maki', 'أورا ماكي كراب تمبورا', 260, 'Inside-out roll with crab tempura.', 'رول مقلوب بالكراب تمبورا.'),
        $item('ura', 'Salmon Ura Maki', 'أورا ماكي سلمون', 380, 'Inside-out roll with fresh salmon.', 'رول مقلوب بالسلمون الطازج.'),
        $item('ura', 'Tuna Ura Maki', 'أورا ماكي تونة', 360, 'Inside-out roll with fresh tuna.', 'رول مقلوب بالتونة الطازجة.'),
        $item('ura', 'Shrimp Tempura Ura Maki', 'أورا ماكي شريمب تمبورا', 320, 'Inside-out roll with shrimp tempura.', 'رول مقلوب بالشريمب تمبورا.'),

        $item('hotura', 'Salmon Hot Ura Maki', 'هوت أورا ماكي سلمون', 390, 'Hot inside-out roll with salmon.', 'رول مقلوب ساخن بالسلمون.'),
        $item('hotura', 'Crab Hot Ura Maki', 'هوت أورا ماكي كراب', 280, 'Hot inside-out roll with crab.', 'رول مقلوب ساخن بالكراب.'),
        $item('hotura', 'Tuna Hot Ura Maki', 'هوت أورا ماكي تونة', 380, 'Hot inside-out roll with tuna.', 'رول مقلوب ساخن بالتونة.'),
        $item('hotura', 'Shrimp Tempura Hot Ura Maki', 'هوت أورا ماكي شريمب تمبورا', 340, 'Hot inside-out roll with shrimp tempura.', 'رول مقلوب ساخن بالشريمب تمبورا.'),

        $item('hoso', 'Crab Hoso Maki 6 Pieces', 'هوسو ماكي كراب ٦ قطع', 390, '6 thin rolls with crab.', '٦ قطع رول رفيع بالكراب.'),
        $item('hoso', 'Ocean Pearls Hoso Maki 6 Pieces', 'هوسو ماكي أوشن بيرلز ٦ قطع', 590, '6 thin rolls with caviar.', '٦ قطع رول رفيع بالكافيار.'),
        $item('hoso', 'Shrimp Hoso Maki 6 Pieces', 'هوسو ماكي جمبري ٦ قطع', 480, '6 thin rolls with shrimp.', '٦ قطع رول رفيع بالجمبري.'),
        $item('hoso', 'Salmon Hoso Maki 6 Pieces', 'هوسو ماكي سلمون ٦ قطع', 510, '6 thin rolls with salmon.', '٦ قطع رول رفيع بالسلمون.'),
        $item('hoso', 'Avocado Hoso Maki 6 Pieces', 'هوسو ماكي أفوكادو ٦ قطع', 380, '6 thin rolls with avocado.', '٦ قطع رول رفيع بالأفوكادو.', 1),
        $item('hoso', 'Shrimp Tempura Hoso Maki 6 Pieces', 'هوسو ماكي شريمب تمبورا ٦ قطع', 490, '6 thin rolls with shrimp tempura.', '٦ قطع رول رفيع بالشريمب تمبورا.'),
        $item('hoso', 'Cucumber Hoso Maki 6 Pieces', 'هوسو ماكي خيار ٦ قطع', 280, '6 thin rolls with cucumber.', '٦ قطع رول رفيع بالخيار.', 1),

        // The menu says "pieces of your choice" without naming them.
        $item('friedhoso', 'Fried Hoso', 'هوسو مقلي', 340, '6 fried pieces with spicy cream cheese, teriyaki and caviar. Write the filling you want in the order note.', '٦ قطع مقلية مع كريم تشيز حار وترياكي وكافيار. اكتب الحشوة اللي تحبها في ملاحظات الطلب.'),

        $item('nigiri', 'Oushi Nigiri Plater 10 Pcs', 'طبق نيجيري أوشي ١٠ قطع', 1150, '2 pieces each of salmon, tuna, octopus, crab and shrimp.', 'قطعتين من كل من السلمون والتونة والأخطبوط والكراب والجمبري.'),
        $item('nigiri', 'Octopus Nigiri Per Piece', 'نيجيري أخطبوط بالقطعة', 140, '1 piece.', 'قطعة واحدة.'),
        $item('nigiri', 'Salmon Cheddar Nigiri Per 2 Pcs', 'نيجيري سلمون شيدر قطعتين', 340, '2 pieces with salmon and cheddar.', 'قطعتين بالسلمون والشيدر.'),
        $item('nigiri', 'Salmon Tempura Nigiri Per Piece', 'نيجيري سلمون تمبورا بالقطعة', 150, '1 piece of crispy salmon tempura.', 'قطعة سلمون تمبورا مقرمشة.'),
        $item('nigiri', 'Crab Tempura Nigiri Per 2 Pcs', 'نيجيري كراب تمبورا قطعتين', 210, '2 pieces of crab tempura.', 'قطعتين كراب تمبورا.'),
        $item('nigiri', 'Sea Bass Nigiri Per Piece', 'نيجيري قاروص بالقطعة', 100, '1 piece.', 'قطعة واحدة.'),
        $item('nigiri', 'Shrimp Tempura Nigiri Per One Piece', 'نيجيري شريمب تمبورا بالقطعة', 140, '1 piece of crispy shrimp tempura.', 'قطعة شريمب تمبورا مقرمشة.'),
        $item('nigiri', 'Salmon Nigiri Per Piece', 'نيجيري سلمون بالقطعة', 140, '1 piece.', 'قطعة واحدة.'),
        $item('nigiri', 'Crab Nigiri Per Piece', 'نيجيري كراب بالقطعة', 80, '1 piece.', 'قطعة واحدة.'),
        $item('nigiri', 'Salmon Avocado Nigiri Per 2 Pcs', 'نيجيري سلمون أفوكادو قطعتين', 340, '2 pieces with salmon and avocado.', 'قطعتين بالسلمون والأفوكادو.'),
        $item('nigiri', 'Tataki Salmon Nigiri Per Piece', 'نيجيري تاتاكي سلمون بالقطعة', 150, '1 piece of tataki salmon.', 'قطعة تاتاكي سلمون.'),
        $item('nigiri', 'Avocado Nigiri Per Piece', 'نيجيري أفوكادو بالقطعة', 90, '1 piece.', 'قطعة واحدة.', 1),
        $item('nigiri', 'Tataki Tuna Nigiri Per 2 Pcs', 'نيجيري تاتاكي تونة قطعتين', 310, '2 pieces of tataki tuna.', 'قطعتين تاتاكي تونة.'),
        $item('nigiri', 'Tuna Nigiri Per Piece', 'نيجيري تونة بالقطعة', 150, '1 piece.', 'قطعة واحدة.'),
        $item('nigiri', 'Squid Nigiri Per Piece', 'نيجيري سبيط بالقطعة', 120, '1 piece.', 'قطعة واحدة.'),

        $item('sashimi', 'Oushi Sashimi 10 Pcs', 'ساشيمي أوشي ١٠ قطع', 999, '2 pieces each of salmon, tuna, octopus, crab and shrimp.', 'قطعتين من كل من السلمون والتونة والأخطبوط والكراب والجمبري.'),
        $item('sashimi', 'Salmon Sashimi', 'ساشيمي سلمون', 420, 'Sliced fresh salmon.', 'شرائح سلمون طازج.'),
        $item('sashimi', 'Squid Sashimi 5 Pcs', 'ساشيمي سبيط ٥ قطع', 490, '5 slices of squid.', '٥ شرائح سبيط.'),
        $item('sashimi', 'Tuna Sashimi', 'ساشيمي تونة', 470, 'Sliced tuna.', 'شرائح تونة.'),
        $item('sashimi', 'Tataki Salmon Sashimi', 'ساشيمي تاتاكي سلمون', 490, 'Seared salmon in ponzu.', 'سلمون محمر بصوص البونزو.'),
        $item('sashimi', 'Octopus Sashimi 5 Pcs', 'ساشيمي أخطبوط ٥ قطع', 570, '5 slices of octopus.', '٥ شرائح أخطبوط.'),
        $item('sashimi', 'Tataki Tuna Sashimi', 'ساشيمي تاتاكي تونة', 490, 'Seared tuna in ponzu.', 'تونة محمرة بصوص البونزو.'),
        $item('sashimi', 'Sea Bass Sashimi', 'ساشيمي قاروص', 340, 'Sliced sea bass.', 'شرائح قاروص.'),

        $item('gunkan', 'Ocean Pearls Gunkan Per 2 Pieces', 'جونكان أوشن بيرلز قطعتين', 430, '2 pieces with red or black caviar.', 'قطعتين بالكافيار الأحمر أو الأسود.', 0, [$pick('Caviar', 'Red', 'Black')]),
        $item('gunkan', 'Shrimp Gunkan Per 2 Pieces', 'جونكان جمبري قطعتين', 330, '2 pieces with diced shrimp and cream cheese.', 'قطعتين بمكعبات الجمبري والكريم تشيز.'),
        $item('gunkan', 'Tuna Gunkan Per 2 Pieces', 'جونكان تونة قطعتين', 370, '2 pieces with diced tuna and cream cheese.', 'قطعتين بمكعبات التونة والكريم تشيز.'),
        $item('gunkan', 'Salmon Gunkan Per 2 Pieces', 'جونكان سلمون قطعتين', 350, '2 pieces with diced salmon and cream cheese.', 'قطعتين بمكعبات السلمون والكريم تشيز.'),

        $item('temaki', 'Crab Temaki', 'تيماكي كراب', 280, 'Seaweed cone with rice and crab.', 'كون أعشاب بحرية بالأرز والكراب.'),
        $item('temaki', 'Caviar Temaki', 'تيماكي كافيار', 430, 'Seaweed cone with rice and caviar.', 'كون أعشاب بحرية بالأرز والكافيار.'),
        $item('temaki', 'Paste Temaki', 'تيماكي بيست', 380, 'Shrimp tempura, salmon and shrimp mix with the sauce you choose.', 'شريمب تمبورا وسلمون وخليط الجمبري مع الصوص اللي تختاره.', 0, [$pick('Sauce', 'Creamy cheese', 'Spicy mayo')]),
        $item('temaki', 'Eel Temaki', 'تيماكي إيل', 360, 'Seaweed cone with rice and eel.', 'كون أعشاب بحرية بالأرز والإيل.'),

        $item('oshi', 'Salmon Oshi Sushi', 'أوشي سوشي سلمون', 390, 'Pressed sushi with salmon.', 'سوشي مضغوط بالسلمون.'),
        $item('oshi', 'Shrimp Tempura Oshi Sushi', 'أوشي سوشي شريمب تمبورا', 380, 'Pressed sushi with shrimp tempura.', 'سوشي مضغوط بالشريمب تمبورا.'),
        $item('oshi', 'Tuna Oshi Sushi', 'أوشي سوشي تونة', 380, 'Pressed sushi with tuna.', 'سوشي مضغوط بالتونة.'),
        $item('oshi', 'Smoked Salmon Oshi Sushi', 'أوشي سوشي سلمون مدخن', 490, 'Pressed sushi with smoked salmon.', 'سوشي مضغوط بالسلمون المدخن.'),
        $item('oshi', 'Shrimp Oshi Sushi', 'أوشي سوشي جمبري', 370, 'Pressed sushi with shrimp.', 'سوشي مضغوط بالجمبري.'),
        $item('oshi', 'Signature Oshi Sushi 6 Pcs', 'سيجنتشر أوشي سوشي ٦ قطع', 850, 'A selection of 6 pressed sushi pieces.', 'تشكيلة ٦ قطع سوشي مضغوط.'),
        $item('oshi', 'Spicy Tuna Oshi Sushi', 'أوشي سوشي تونة حارة', 430, 'Pressed sushi with spicy tuna.', 'سوشي مضغوط بالتونة الحارة.'),

        $item('boats', 'Oushi Party Boat (Set 1) 60 Pcs', 'أوشي بارتي بوت (سيت ١) ٦٠ قطعة', 4500, '60 pcs: 8 each of Philadelphia, Oushi crispy, Pink Panther, California, Samurai, Fire Crab and hot ura shrimp tempura, and 4 Crown Crunch.', '٦٠ قطعة: ٨ من كل من فيلادلفيا وأوشي كريسبي وبينك بانثر وكاليفورنيا وساموراي وفاير كراب وهوت أورا شريمب تمبورا، و٤ كراون كرانش.'),
        $item('boats', 'Oushi Party Boat (Set 2) 60 Pcs', 'أوشي بارتي بوت (سيت ٢) ٦٠ قطعة', 4500, '60 pcs: 8 each of hot ura shrimp tempura, Fire Crab, Samurai crunch, California, Oushi crispy and Pink Panther, 6 hot lemon and 6 salmon hoso.', '٦٠ قطعة: ٨ من كل من هوت أورا شريمب تمبورا وفاير كراب وساموراي كرانش وكاليفورنيا وأوشي كريسبي وبينك بانثر، ٦ هوت ليمون و٦ هوسو سلمون.'),

        $item('sauces', 'Cream Cheese', 'كريم تشيز', 150, 'Extra cream cheese.', 'كريم تشيز إضافي.', 1),
        $item('sauces', 'Ginger', 'جنزبيل', 75, 'Extra ginger.', 'جنزبيل إضافي.', 1),
        $item('sauces', 'Wasabi', 'واسابي', 60, 'Extra wasabi.', 'واسابي إضافي.', 1),
        $item('sauces', 'Wasabi Mayo', 'واسابي مايو', 65, 'Mayonnaise with wasabi.', 'مايونيز بالواسابي.', 1),
    ],
];
