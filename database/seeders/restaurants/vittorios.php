<?php

/**
 * Vittorio's, Maadi - Degla.
 * Names, prices and location from its Talabat page on 2027-01-01.
 * Left out: "Shrimps" and "New Zealand Mussels", whose price depends on a size
 * Talabat's site does not show.
 */

$item = fn (string $section, string $name, string $ar, float $price, string $about, string $aboutAr, int $veg = 0, array $choices = []) => [
    'section' => $section, 'name' => $name, 'name_ar' => $ar, 'price' => $price, 'about' => $about, 'about_ar' => $aboutAr, 'veg' => $veg, 'choices' => $choices,
];
$pick = fn (string $name, string ...$labels) => [[
    'name' => $name, 'type' => 'single', 'min' => 0, 'max' => 0, 'required' => 'on',
    'values' => array_map(fn ($label) => ['label' => $label, 'optionPrice' => '0'], $labels),
]];

return [
    'slug' => 'vittorios',
    'name' => "Vittorio's",
    'name_ar' => 'فيتوريوز',
    // Placeholders: Talabat does not show the real ones. Change them in the admin.
    'phone' => '+2000000505460',
    'email' => 'vittorios@example.invalid',
    'address' => 'Degla, Maadi, Cairo',
    'address_ar' => 'دجلة، المعادي، القاهرة',
    'lat' => 29.9618125,
    'lng' => 31.2769375,
    // Talabat showed neither of these two.
    'minimum_order' => 0,
    'delivery_time' => '30-40 min',
    'cuisines' => ['Italian', 'Pizza', 'Pasta'],

    'sections' => [
        'hot' => ['name' => 'Hot Appetizers', 'name_ar' => 'المقبلات الساخنة'],
        'cold' => ['name' => 'Cold Appetizers', 'name_ar' => 'المقبلات الباردة'],
        'pizza' => ['name' => 'Pizza', 'name_ar' => 'بيتزا', 'shared' => true],
        'pasta' => ['name' => 'Pasta', 'name_ar' => 'مكرونة', 'shared' => true],
        'main' => ['name' => 'Main Courses', 'name_ar' => 'الأطباق الرئيسية'],
        'seafood' => ['name' => 'Seafood', 'name_ar' => 'مأكولات بحرية', 'shared' => true],
        'sides' => ['name' => 'Side Orders', 'name_ar' => 'الأصناف الجانبية'],
        'drinks' => ['name' => 'Beverages', 'name_ar' => 'مشروبات', 'shared' => true],
    ],

    'items' => [
        $item('hot', 'Funghi Trifolatti (V)', 'فونجي ترايفولاتي', 165.3, 'Mushrooms sautéed with garlic and olive oil.', 'مشروم سوتيه بالثوم وزيت الزيتون.', 1),
        $item('hot', 'Sardines Siciliano', 'ساردين سيسليانو', 148.2, 'Boneless sardines fried with garlic and herbs.', 'ساردين مخلي مقلي بالثوم والأعشاب.'),
        $item('hot', 'Melenzane Parmigiana', 'ميلانيز بارميجانا', 148.2, 'Baked eggplant with tomato sauce, mozzarella and Parmesan.', 'باذنجان في الفرن بصوص الطماطم والموتزاريلا والبارميزان.', 1),
        $item('hot', 'Zuppa Del Giorno', 'زوبا ديل جيورنو', 91.2, 'Soup of the day.', 'شوربة اليوم.'),
        $item('hot', 'Verdura Marinate (V)', 'فيرديورا ماريناتي', 91.2, 'Grilled vegetables marinated in herbs, garlic and olive oil.', 'خضار مشوي متبل بالأعشاب والثوم وزيت الزيتون.', 1),

        $item('cold', 'Bresaola E Rucola', 'بريزاولا إي ريكولا', 171, 'Cured beef with rocca and Parmesan.', 'لحم بقري مقدد مع جرجير وبارميزان.'),
        $item('cold', 'Insalata Caprese', 'إنسلاطة كابريزي', 153.9, 'Tomato and mozzarella with Italian dressing.', 'طماطم وموتزاريلا بالصوص الإيطالي.', 1),
        $item('cold', 'Aringhe Affumicata', 'أرنجي أفوميكاتا', 136.8, 'Smoked herring with rocca, olive oil and lemon.', 'رنجة مدخنة مع جرجير وزيت زيتون وليمون.'),
        $item('cold', 'Insalata Di Pomodoro E Cipolla', 'إنسلاطة دي بومودورو إي شيبولا', 102.6, 'Tomato and onion salad.', 'سلطة طماطم وبصل.', 1),
        $item('cold', 'Insalata Mista / Verdi', 'إنسلاطة ميستا / فيردي', 125.4, 'Mixed or green salad, as you choose.', 'سلطة مشكلة أو خضراء حسب اختيارك.', 1, $pick('Salad', 'Mixed', 'Green')),
        $item('cold', 'Insalata Di La Casa', 'إنسلاطة دي لا كازا', 171, 'House salad with tuna, eggs, olives and vegetables.', 'سلطة البيت بالتونة والبيض والزيتون والخضار.'),
        $item('cold', 'Insalata Di Cesare', 'انسلاطة دي سيزر', 108.3, 'Caesar salad with Parmesan and croutons.', 'سلطة سيزر بالبارميزان والخبز المحمص.'),

        $item('pizza', 'Luca', 'لوكا', 239.4, 'Grilled chicken, sweet corn and sweet pepper.', 'دجاج مشوي وذرة حلوة وفلفل حلو.'),
        $item('pizza', 'Pancetta Di Bovino Pizza', 'بيتزا بيف بيكون', 239.4, 'Beef bacon, mushrooms and mozzarella.', 'بيف بيكون ومشروم وموتزاريلا.'),
        $item('pizza', 'Aglio E Oglio Pizza', 'بيتزا أليو يليو', 102.6, 'Italian garlic bread.', 'خبز إيطالي بالثوم.', 1),
        $item('pizza', 'Margherita Pizza (V)', 'بيتزا مارجريتا', 182.4, 'Tomato, mozzarella and oregano.', 'طماطم وموتزاريلا وأوريجانو.', 1),
        $item('pizza', 'Neapoletana Pizza', 'بيتزا نابوليتانا', 250.8, 'Tomato, anchovies, black olives and mozzarella.', 'طماطم وأنشوجة وزيتون أسود وموتزاريلا.'),
        $item('pizza', 'Quattro Stagioni Pizza', 'بيتزا كواترو ستاجيوني', 205.2, 'Smoked turkey, olives, artichoke, mushrooms and mozzarella.', 'تركي مدخن وزيتون وخرشوف ومشروم وموتزاريلا.'),
        $item('pizza', 'Capricciosa Pizza', 'بيتزا كابريتشوزا', 165.3, 'Beef sausage, mushrooms, artichoke and mozzarella.', 'سوسيس بقري ومشروم وخرشوف وموتزاريلا.'),
        $item('pizza', 'Prosciutto Funghi Pizza', 'بيتزا بروشوتو فونجي', 205.2, 'Smoked turkey, mushrooms and mozzarella.', 'تركي مدخن ومشروم وموتزاريلا.'),
        $item('pizza', 'Vegetariana Pizza (V)', 'بيتزا فيجيتريانا', 193.8, 'Grilled mushrooms, peppers and eggplant with mozzarella.', 'مشروم وفلفل وباذنجان مشوي مع موتزاريلا.', 1),
        $item('pizza', 'Florentine Pizza (V)', 'بيتزا فيورنتينا', 193.8, 'Spinach, egg, tomato and mozzarella.', 'سبانخ وبيض وطماطم وموتزاريلا.', 1),
        $item('pizza', 'Bresaola E Rucola Pizza', 'بيتزا بريزاولا اي روكولا', 216.6, 'Cured beef, rocca, mozzarella and Parmesan.', 'لحم مقدد وجرجير وموتزاريلا وبارميزان.'),
        $item('pizza', 'Quattro Formaggi Pizza (V)', 'بيتزا كواترو فورماجي', 205.2, 'Four cheeses with tomato.', 'أربع أنواع جبنة مع طماطم.', 1),
        $item('pizza', 'Pugliese Pizza', 'بيتزا بولييزي', 205.2, 'Tuna, onion and mozzarella.', 'تونة وبصل وموتزاريلا.'),
        $item('pizza', 'Pepperoni Pizza', 'بيتزا بيبروني', 205.2, 'Pepperoni and mozzarella.', 'بيبروني وموتزاريلا.'),
        $item('pizza', 'Hawaiian Pizza', 'بيتزا هاواي', 205.2, 'Smoked turkey, pineapple, tomato and mozzarella.', 'تركي مدخن وأناناس وطماطم وموتزاريلا.'),
        $item('pizza', 'Salmon Pizza', 'بيتزا سلمون', 273.6, 'Pizza topped with salmon.', 'بيتزا بالسلمون.'),
        $item('pizza', "Vittorio's Pizza", 'بيتزا فيتوريوز', 239.4, 'Chicken breast, mushrooms and onion.', 'صدور دجاج ومشروم وبصل.'),
        $item('pizza', 'Salmony Pizza', 'بيتزا سالمونى', 233.7, 'Smoked salmon, mozzarella, tomato and onion.', 'سلمون مدخن وموتزاريلا وطماطم وبصل.'),
        $item('pizza', 'Pescatora Pizza', 'بيتزا بيسكاتورا', 233.7, 'Mixed seafood and mozzarella.', 'سي فود مشكل وموتزاريلا.'),

        $item('pasta', 'Penne Pasta Quattro Formaggi', 'بيني باستا كواترو فورماجي', 210.9, 'Penne in a four-cheese sauce.', 'مكرونة بيني بأربع أنواع جبنة.', 1),
        $item('pasta', 'Lasagne', 'لازانيا', 205.2, 'Layered lasagne, with meat sauce or vegetarian.', 'لازانيا طبقات بصوص اللحم أو نباتية.', 0, $pick('Type', 'Meat sauce', 'Vegetarian')),
        $item('pasta', 'Spaghetti Bolognese', 'اسباجيتي بلونيز', 205.2, 'Spaghetti with meat sauce.', 'اسباجيتي بصوص اللحم.'),
        $item('pasta', 'Spaghetti Carbonara', 'اسباجيتي كاربونارا', 222.3, 'Spaghetti with egg, smoked beef and cream.', 'اسباجيتي بالبيض واللحم المدخن والكريمة.'),
        $item('pasta', 'Fettuccine Al Pesto (V)', 'فيتوتشيني أل بيستو', 193.8, 'Fettuccine with basil pesto, pine nuts and Parmesan.', 'فيتوتشيني ببيستو الريحان والصنوبر والبارميزان.', 1),
        $item('pasta', 'Fettuccine Alfredo (V)', 'فيتوتشيني ألفريدو', 210.9, 'Fettuccine with mushrooms and cream.', 'فيتوتشيني بالمشروم والكريمة.', 1),
        $item('pasta', 'Penne Al Arrabbiata (V)', 'بنا أربياتا', 182.4, 'Penne in spicy tomato sauce.', 'بيني بصوص طماطم حار.', 1),
        $item('pasta', 'Penne Alla Putanesca', 'بنا ألا بوتانيسكا', 165.3, 'Penne with tomato, garlic, capers and olives.', 'بيني بالطماطم والثوم والكابري والزيتون.'),
        $item('pasta', 'Penne Alla Siciliana (V)', 'بنا ألا سيسيليانا', 188.1, 'Penne with eggplant, basil, tomato and Parmesan.', 'بيني بالباذنجان والريحان والطماطم والبارميزان.', 1),
        $item('pasta', 'Penne Da Vinci', 'بنا دا فينشي', 250.8, 'Penne with beef bacon, cream and tomato.', 'بيني بالبيف بيكون والكريمة والطماطم.'),
        $item('pasta', 'Risotto Al Funghi (V)', 'ريزوتو أل فونجي', 262.2, 'Creamy risotto with mushrooms.', 'ريزوتو كريمي بالمشروم.', 1),
        $item('pasta', 'Spinach Lasagne', 'لازانيا سبانخ', 193.8, 'Lasagne with spinach, mozzarella and tomato sauce.', 'لازانيا بالسبانخ والموتزاريلا وصوص الطماطم.', 1),
        $item('pasta', 'Spaghetti Piscatora', 'إسباجيتي بيسكاتورا', 233.7, 'Spaghetti with seafood and tomato sauce.', 'اسباجيتي بالسي فود وصوص الطماطم.'),
        $item('pasta', 'Risotto Piscatora', 'ريزوتو بيسكاتورا', 267.9, 'Seafood risotto with a little cream.', 'ريزوتو سي فود بلمسة كريمة.'),
        $item('pasta', 'Spaghetti Con Cozze', 'اسباجيتي كون كوزى', 233.7, 'Spaghetti with mussels, in tomato or cream sauce.', 'اسباجيتي ببلح البحر بصوص الطماطم أو الكريمة.', 0, $pick('Sauce', 'Tomato', 'Cream')),
        $item('pasta', 'Fettuccine Al Salmone', 'فيتوتشيني أل سلمون', 250.8, 'Fettuccine with smoked salmon, rosé sauce and Parmesan.', 'فيتوتشيني بالسلمون المدخن والصوص الوردي والبارميزان.'),

        $item('main', 'Pollo Grigliato Chicken Breasts', 'صدور دجاج بولو مشوية', 239.4, 'Marinated grilled chicken breasts.', 'صدور دجاج متبلة ومشوية.'),
        $item('main', 'Pollo Chicken Breasts With Spinach', 'صدور دجاج بولو بالسبانخ', 256.5, 'Chicken breasts with spinach in cream sauce.', 'صدور دجاج بالسبانخ وصوص الكريمة.'),
        $item('main', 'Pollo Fritto Chicken Breasts', 'صدور دجاج مقلية بولو', 239.4, 'Breaded fried chicken breasts.', 'صدور دجاج بانيه مقلية.'),
        $item('main', 'Beef fillet with rosemary sauce', 'فيليه بقري مع صوص الروزمارى', 353.4, 'Beef fillet in rosemary sauce.', 'فيليه بقري بصوص الروزماري.'),
        $item('main', 'Grilled fillet', 'فيليه مشوي', 342, 'Grilled fillet with balsamic sauce.', 'فيليه مشوي بصوص البلسمك.'),
        $item('main', 'Pollo Al Pepperoni', 'بوللو أل بيبروني', 239.4, 'Chicken breasts with sweet peppers, tomato and oregano, and a side.', 'صدور دجاج بالفلفل الحلو والطماطم والأوريجانو مع طبق جانبي.'),
        $item('main', 'Pollo Maria Luisa', 'بوللو ماريا لويزا', 256.5, 'Chicken breasts in mushroom cream sauce, with a side.', 'صدور دجاج بصوص المشروم والكريمة مع طبق جانبي.'),
        $item('main', 'Pollo Valdostana', 'بوللو فالدوستانا', 256.5, 'Chicken breasts with salami and mozzarella, and a side.', 'صدور دجاج بالسلامي والموتزاريلا مع طبق جانبي.'),
        $item('main', 'Filetto Al Pepe Verde', 'فيلتو أل بيبي فيردي', 353.4, 'Fillet steak in green pepper sauce, with a side.', 'ستيك فيليه بصوص الفلفل الأخضر مع طبق جانبي.'),
        $item('main', 'Filetto Diana', 'فليتو ديانا', 353.4, 'Fillet steak with mushrooms, cream and mustard, and a side.', 'ستيك فيليه بالمشروم والكريمة والمستردة مع طبق جانبي.'),
        $item('main', 'Filetto Alla Pizzaiola', 'فليتو ألا بيتزايولا', 353.4, 'Fillet steak with mozzarella, garlic and tomato sauce, and a side.', 'ستيك فيليه بالموتزاريلا والثوم وصوص الطماطم مع طبق جانبي.'),
        $item('main', 'Spezzatino Di Filet', 'سبيتزاتينو دي فيلت', 353.4, 'Fillet strips with mushrooms, onion and gravy, and a side.', 'شرائح فيليه بالمشروم والبصل وصوص الجريفي مع طبق جانبي.'),
        $item('main', 'Scaloppine Al Limone', 'إسكالوبيني أل ليموني', 330.6, 'Veal escalope in lemon sauce, with a side.', 'إسكالوب بتلو بصوص الليمون مع طبق جانبي.'),
        $item('main', 'Scaloppine Al Funghi', 'إسكالوبيني أل فونجي', 330.6, 'Veal escalope in creamy mushroom sauce, with a side.', 'إسكالوب بتلو بصوص الكريمة والمشروم مع طبق جانبي.'),
        $item('main', 'Involtini Di Vitello', 'إنفولتيني دي فيتللو', 336.3, 'Veal rolls filled with spinach and mozzarella in tomato sauce.', 'رول بتلو محشي سبانخ وموتزاريلا بصوص الطماطم.'),
        $item('main', 'Scaloppine Saltimbocca', 'إسكالوبيني سالتيمبوكا', 330.6, 'Veal escalope with beef bacon and butter sauce, and a side.', 'إسكالوب بتلو بالبيف بيكون وصوص الزبدة مع طبق جانبي.'),
        $item('main', 'Scaloppine Al Rosemary', 'سكالوبيني روزماري', 330.6, 'Veal escalope with rosemary, and a side.', 'إسكالوب بتلو بالروزماري مع طبق جانبي.'),

        $item('seafood', 'Fried Shrimp With Tartar Sauce', 'جمبري مقلي مع صوص تارتار', 159.6, 'Fried shrimp with tartar dip.', 'جمبري مقلي مع صوص التارتار.'),
        $item('seafood', 'Gambaretti Al Arrabbiata', 'جمبرى أرابيتا', 153.9, 'Shrimp with onion and peppers in spicy tomato sauce.', 'جمبري بالبصل والفلفل وصوص الطماطم الحار.'),
        $item('seafood', 'Calamari Fritti', 'كاليماري فريتي', 142.5, 'Fried calamari.', 'كاليماري مقلي.'),
        $item('seafood', 'Insalata Di Mare', 'إنسلاطة دي ماري', 159.6, 'Italian seafood salad.', 'سلطة سي فود إيطالية.'),
        $item('seafood', 'Salmone Affumicato Con Gambaretti', 'سلمون أفوميكاتو كون جمبريتي', 176.7, 'Smoked salmon and shrimp with rosé sauce.', 'سلمون مدخن وجمبري بالصوص الوردي.'),

        $item('sides', 'Porzione Di Patata', 'برزيوني دي بتاتا', 57, 'Chips or sautéed potatoes.', 'بطاطس مقلية أو سوتيه.', 1, $pick('Potatoes', 'Chips', 'Sautéed')),
        $item('sides', 'French Fries', 'فرنش فرايز', 57, 'A side of fries.', 'طبق بطاطس مقلية.', 1),
        $item('sides', 'Rice', 'أرز', 57, 'A side of rice.', 'طبق أرز.', 1),
        // Talabat lists these three under Pizzas, at topping prices.
        $item('sides', 'Extra Vegetables', 'خضروات إضافية', 34.2, 'Extra vegetables for your pizza.', 'خضروات إضافية للبيتزا.', 1),
        $item('sides', 'Extra Meat', 'لحم إضافي', 68.4, 'Extra meat for your pizza.', 'لحم إضافي للبيتزا.'),
        $item('sides', 'Extra Cheese', 'جبنة إضافية', 39.9, 'Extra cheese for your pizza.', 'جبنة إضافية للبيتزا.', 1),

        $item('drinks', 'Pepsi Can', 'بيبسي علب', 45.6, 'Chilled can.', 'علبة مثلجة.', 1),
        $item('drinks', 'Mineral Water Small', 'مياه معدنية صغيرة', 22.8, 'Small bottle.', 'زجاجة صغيرة.', 1),
        $item('drinks', 'Mirinda Apple Can', 'ميرندا تفاح علب', 45.6, 'Chilled can.', 'علبة مثلجة.', 1),
        $item('drinks', 'Mirinda Orange Can', 'ميرندا برتقال علب', 45.6, 'Chilled can.', 'علبة مثلجة.', 1),
        $item('drinks', '7 Up Can', 'سفن آب علب', 34.2, 'Chilled can.', 'علبة مثلجة.', 1),
        $item('drinks', 'Lemon Mint Juice', 'عصير ليمون بالنعناع', 57, 'Fresh lemon juice with mint.', 'عصير ليمون طازج بالنعناع.', 1),
        $item('drinks', 'Lemon Juice', 'عصير ليمون', 57, 'Fresh lemon juice.', 'عصير ليمون طازج.', 1),
    ],
];
