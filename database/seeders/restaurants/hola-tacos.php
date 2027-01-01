<?php

/**
 * Hola Tacos, Maadi.
 * Names, prices and location from its Talabat page on 2027-01-01. Prices are the
 * full ones, without Talabat's own offers. "Best sellers" repeats other items, so
 * it is left out.
 */

$item = fn (string $section, string $name, string $ar, float $price, string $about, string $aboutAr, int $veg = 0, array $choices = []) => [
    'section' => $section, 'name' => $name, 'name_ar' => $ar, 'price' => $price, 'about' => $about, 'about_ar' => $aboutAr, 'veg' => $veg, 'choices' => $choices,
];
$pick = fn (string $name, string ...$labels) => [[
    'name' => $name, 'type' => 'single', 'min' => 0, 'max' => 0, 'required' => 'on',
    'values' => array_map(fn ($label) => ['label' => $label, 'optionPrice' => '0'], $labels),
]];

return [
    'slug' => 'hola-tacos',
    'name' => 'Hola Tacos',
    'name_ar' => 'هولا تاكوس',
    // Placeholders: Talabat does not show the real ones. Change them in the admin.
    'phone' => '+2000000625744',
    'email' => 'hola-tacos@example.invalid',
    'address' => 'Maadi, Cairo',
    'address_ar' => 'المعادي، القاهرة',
    'lat' => 29.96075121335335,
    'lng' => 31.270768015738565,
    // Talabat showed neither of these two.
    'minimum_order' => 0,
    'delivery_time' => '30-40 min',
    'cuisines' => ['Mexican', 'Sandwiches'],

    'sections' => [
        'combos' => ['name' => 'Combo Meals', 'name_ar' => 'وجبات الكومبو'],
        'tacos' => ['name' => 'Tacos', 'name_ar' => 'التاكو'],
        'quesadillas' => ['name' => 'Quesadillas', 'name_ar' => 'الكاساديا'],
        'burritos' => ['name' => 'Burritos', 'name_ar' => 'البوريتو'],
        'bowls' => ['name' => 'Burrito Bowls', 'name_ar' => 'بوريتو بولز'],
        'wraps' => ['name' => 'Mexican Wraps', 'name_ar' => 'رول'],
        'share' => ['name' => 'Share Box Options', 'name_ar' => 'خيارات صندوق المشاركة'],
        'appetizers' => ['name' => 'Appetizers', 'name_ar' => 'المقبلات'],
        'dips' => ['name' => 'Dips and sauces', 'name_ar' => 'الصوصات والصلصة'],
        'desserts' => ['name' => 'Desserts', 'name_ar' => 'حلويات', 'shared' => true],
        'drinks' => ['name' => 'Beverages', 'name_ar' => 'مشروبات', 'shared' => true],
    ],

    'items' => [
        $item('combos', 'The Fizzy Crunch Box', 'كوكاكولا كراش كومبو', 250, 'Fried chicken tacos with a Coca-Cola.', 'تاكو دجاج مقلي مع كوكاكولا.'),
        $item('combos', 'The Cheesy Chill Combo', 'كاساديا جبنة مع صوص كريمة حامضة بالنعناع و شيري كولا', 330, 'Spinach and cheese quesadillas with mint sour cream and a cherry cola.', 'كاساديا سبانخ وجبنة مع صوص كريمة حامضة بالنعناع وشيري كولا.', 1),
        $item('combos', 'Garden Quesadilla Combo', 'كومبو كاساديا الحديقة', 355, 'Crispy quesadilla with vegetables and melted cheese, with sides.', 'كاساديا مقرمشة بالخضار والجبنة السايحة مع أصناف جانبية.', 1),
        $item('combos', 'El Birria Combo', 'تاكو بيريا مع شيري كولا', 370, 'Birria tacos and a cherry cola.', 'تاكو بيريا مع شيري كولا.'),

        $item('tacos', 'Grilled Chicken Tacos', 'تاكو دجاج مشوي', 205, '2 soft tacos with Cajun chicken, BBQ sauce and mint sour cream.', '٢ تاكو طري بدجاج كاجن وصوص باربيكيو وكريمة حامضة بالنعناع.'),
        $item('tacos', 'Buffalo Fried Chicken Tacos', 'تاكو الدجاج المقلي مع صلصة البافالو', 225, '2 soft tacos with crispy buffalo chicken, cheddar and pico de gallo.', '٢ تاكو طري بدجاج بافلو مقرمش وشيدر وبيكو دي جالو.'),
        $item('tacos', 'Pulled Beef Tacos', 'تاكو لحم بولد', 260, '2 soft tacos with slow-cooked beef, sundried tomato and chimichurri.', '٢ تاكو طري بلحم مطهو ببطء وطماطم مجففة وتشيميشوري.'),
        $item('tacos', 'Chili Con Carne Tacos', 'تاكو الحم المفروم الحار', 245, '2 soft tacos with spicy minced beef, beans, corn and mint sour cream.', '٢ تاكو طري بلحم مفروم حار وفاصوليا وذرة وكريمة حامضة بالنعناع.'),
        $item('tacos', 'Birria Tacos', 'تاكو بيريا', 300, '2 birria-dipped tacos with slow-cooked beef, cheddar and chimichurri.', '٢ تاكو بصوص البيريا ولحم مطهو ببطء وشيدر وتشيميشوري.'),
        $item('tacos', 'Oriental sausages taco', 'تاكو السوسيس الشرقى', 185, 'Soft tacos with oriental sausage, cheddar and bell peppers.', 'تاكو طري بالسجق الشرقي والشيدر والفلفل الألوان.'),

        $item('quesadillas', 'Vegetable Quesadillas', 'كاساديا خضروات', 210, 'Cheddar, mozzarella, peppers, beans and corn, with salsa.', 'شيدر وموتزاريلا وفلفل وفاصوليا وذرة مع صلصة.', 1),
        $item('quesadillas', 'Chicken Quesadillas', 'كاساديا دجاج', 255, 'Grilled chicken, cheddar, peppers and beans, with the salsa you choose.', 'دجاج مشوي وشيدر وفلفل وفاصوليا مع الصلصة اللي تختارها.', 0, $pick('Salsa', 'Red', 'Green')),
        $item('quesadillas', 'Mushroom Spinach Cheese Quesadillas', 'كاساديا المشروم والسبانخ بالجبنة', 215, 'Mushrooms, spinach and melted cheese, with cheese sauce.', 'مشروم وسبانخ وجبنة سايحة مع صوص الجبنة.', 1),
        $item('quesadillas', 'Beef Quesadilla', 'كاساديا بيف', 355, 'Slow-cooked beef, cheddar, peppers and chimichurri, with the salsa you choose.', 'لحم مطهو ببطء وشيدر وفلفل وتشيميشوري مع الصلصة اللي تختارها.', 0, $pick('Salsa', 'Red', 'Green')),

        $item('burritos', 'Chicken Burrito', 'دجاج بوريتو', 315, 'Cajun chicken, Mexican rice, cheddar and pickled onion.', 'دجاج كاجن وأرز مكسيكي وشيدر وبصل مخلل.'),
        $item('burritos', 'Beef Burrito', 'لحم بوريتو', 385, 'Slow-cooked beef, Mexican rice, red cabbage and cheddar.', 'لحم مطهو ببطء وأرز مكسيكي وكرنب أحمر وشيدر.'),
        $item('burritos', 'Breakfast Burrito', 'إفطار بوريتو', 270, 'Eggs, oriental sausage, cheese, tomato and peppers.', 'بيض وسجق شرقي وجبنة وطماطم وفلفل.'),
        $item('burritos', 'Chili Con Carne Burrito', 'بوريتو الحم المفروم الحار', 355, 'Chili con carne, pico de gallo, peppers and chipotle sauce.', 'لحم مفروم حار وبيكو دي جالو وفلفل وصوص شيبوتلي.'),

        $item('bowls', 'Grilled Chicken Burrito Bowl', 'وعاء بوريتو بالدجاج المشوي', 345, 'Mexican rice with BBQ grilled chicken, cheddar, corn and beans.', 'أرز مكسيكي مع دجاج مشوي باربيكيو وشيدر وذرة وفاصوليا.'),
        $item('bowls', 'Pulled Beef Burrito Bowl', 'بوريتو بول بولد بيف', 400, 'Mexican rice with pulled beef, chimichurri, cheddar, corn and beans.', 'أرز مكسيكي مع لحم مفتت وتشيميشوري وشيدر وذرة وفاصوليا.'),
        $item('bowls', 'Chili Con Carne Burrito Bowl', 'بوريتو بول شيلي كون كارني', 385, 'Mexican rice with spicy minced beef, jalapeño, cheddar, corn and beans.', 'أرز مكسيكي مع لحم مفروم حار وهالبينو وشيدر وذرة وفاصوليا.'),

        $item('wraps', 'Crispy Buffalo Chicken wrap', 'بافلو كريسبي تشكن رول', 235, 'Spicy fried chicken with red cabbage slaw.', 'دجاج مقلي حار مع كول سلو الكرنب الأحمر.'),
        $item('wraps', 'Cheesy Grilled Chicken wrap', 'راب دجاج مشوي بالجبنة', 250, 'Grilled chicken with lettuce, peppers and creamy cheese.', 'دجاج مشوي مع خس وفلفل وجبنة كريمي.'),
        $item('wraps', 'Smoky Chimichurri Beef Wrap', 'رول لحم مع صوص التشيميشوري', 290, 'Pulled beef with cheddar, caramelized onion and chimichurri.', 'لحم مفتت مع شيدر وبصل مكرمل وتشيميشوري.'),

        $item('share', 'Share Box With Burrito', 'صندوق المشاركة مع بوريتو', 925, '1 burrito and 3 taco orders to share, with chips.', 'بوريتو و٣ طلبات تاكو للمشاركة مع شيبس.'),
        $item('share', 'Share Box With Quesadilla', 'صندوق المشاركة مع كاساديا', 925, '1 quesadilla and 3 taco orders to share, with chips.', 'كاساديا و٣ طلبات تاكو للمشاركة مع شيبس.'),

        $item('appetizers', 'Cheesy Fries', 'بطاطس بالجبنة', 95, 'Sweet potato fries with melted cheese.', 'بطاطا حلوة مقلية بالجبنة السايحة.', 1),
        $item('appetizers', 'Fries', 'بطاطس مقلية', 75, 'Crispy fries.', 'بطاطس مقرمشة.', 1),
        $item('appetizers', 'Mexican Bean Salad', 'سلطة فاصوليا ميكسيكية', 150, 'Red beans, corn, peppers and tomato topped with nachos.', 'فاصوليا حمراء وذرة وفلفل وطماطم مع ناتشوز.', 1),
        $item('appetizers', 'Chili Fries', 'فرايز حار', 305, 'Skin-on fries with chili con carne, beans, corn and jalapeño.', 'بطاطس بقشرها مع لحم مفروم حار وفاصوليا وذرة وهالبينو.'),
        $item('appetizers', 'Chili Nachos', 'ناتشوز حار', 305, 'Corn chips loaded with the meat you choose, peppers and beans.', 'شيبس ذرة باللحم أو الدجاج اللي تختاره مع فلفل وفاصوليا.', 0, $pick('Topping', 'Chili con carne', 'Pulled beef', 'Fried chicken')),
        $item('appetizers', "Chips N' Salsa", 'شيبس اند صلصة', 95, 'Corn chips with Mexican salsa.', 'شيبس ذرة مع صلصة مكسيكية.', 1),
        $item('appetizers', 'Chicken Strips', 'تشكن ستربس', 195, '4 crunchy strips with cheese sauce.', '٤ قطع ستربس مقرمشة مع صوص الجبنة.'),

        $item('dips', 'Garlic Cilantro Lime Sauce', 'صوص ثوم مع كزبرة وليمون', 45, 'Creamy garlic, cilantro and lime. Contains yogurt.', 'صوص كريمي بالثوم والكزبرة والليمون. يحتوي على زبادي.', 1),
        $item('dips', 'Sour Cream Sauce', 'صوص كريمة حامضة', 45, 'Sour cream dip.', 'صوص الكريمة الحامضة.', 1),
        $item('dips', 'Cheese Sauce', 'صوص جبنة', 50, 'Homemade cheddar sauce with jalapeño.', 'صوص شيدر بيتي بالهالبينو.', 1),
        $item('dips', 'Mexican Salsa Regular', 'صلصة ميكسيكي عادية', 30, 'Tomato salsa with garlic, onion and cilantro.', 'صلصة طماطم بالثوم والبصل والكزبرة.', 1),
        $item('dips', 'Mexican Salsa Spicy', 'صلصة ميكسيكي حارة', 30, 'Tomato salsa with chili peppers.', 'صلصة طماطم بالفلفل الحار.', 1),
        $item('dips', 'Guacamole Sauce', 'صوص جواكامولي', 60, 'Mashed avocado with lime, garlic and olive oil.', 'أفوكادو مهروس بالليمون والثوم وزيت الزيتون.', 1),
        $item('dips', 'Chipotle Sauce', 'صوص شيبوتل', 50, 'Mildly spicy. Contains mayonnaise and yogurt.', 'حار خفيف. يحتوي على مايونيز وزبادي.', 1),
        $item('dips', 'Caramel Sauce', 'صوص كراميل', 30, 'Homemade caramel.', 'كراميل بيتي.', 1),

        $item('desserts', 'Churros', 'شوروز', 80, 'Fried churros with cinnamon sugar and caramel sauce.', 'تشوروز مقلية بالسكر والقرفة مع صوص الكراميل.', 1),

        $item('drinks', 'Popcorn Cola', 'بوبكورن كولا', 90, 'Iced cola with popcorn and caramel flavour.', 'كولا مثلجة بنكهة الفشار والكراميل.', 1),
        $item('drinks', 'Water', 'مياه معدنية', 25, 'Bottled water.', 'زجاجة مياه.', 1),
        $item('drinks', 'Soft Drink', 'مشروب غازي', 40, 'Chilled soft drink.', 'مشروب غازي مثلج.', 1),
        $item('drinks', 'Mojito', 'موهيتو', 120, 'Mojito syrup, lime and mint.', 'شراب موهيتو وليمون ونعناع.', 1),
        $item('drinks', 'Blue Ocean', 'بلو اوشن', 85, 'Cold, zesty drink.', 'مشروب بارد منعش.', 1),
        $item('drinks', 'Cherry Cola', 'شيري كولا', 75, 'Cola with cherry.', 'كولا بالكرز.', 1),
    ],
];
