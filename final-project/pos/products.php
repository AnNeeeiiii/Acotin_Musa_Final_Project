<?php
/**
 * pos/products.php
 * Product catalog for the POS picture grid (books from the ELECTIVECODE shop).
 * Each product: barcode (13 digits, starts with 480), name, category, price, image.
 * Images live in assets/img/products/. An empty image shows a letter placeholder.
 *
 * Usage:  $products = require __DIR__ . '/products.php';
 */

return [

    // Classics
    ['barcode' => '4800000000001', 'name' => 'Pride and Prejudice', 'category' => 'Classics', 'price' => 250.00, 'image' => 'book1.jpg'],
    ['barcode' => '4800000000002', 'name' => 'To Kill a Mockingbird', 'category' => 'Classics', 'price' => 200.00, 'image' => 'book2.jpg'],
    ['barcode' => '4800000000003', 'name' => '1984', 'category' => 'Classics', 'price' => 350.00, 'image' => 'book3.jpg'],
    ['barcode' => '4800000000004', 'name' => 'The Great Gatsby', 'category' => 'Classics', 'price' => 350.00, 'image' => 'book4.jpg'],
    ['barcode' => '4800000000005', 'name' => 'Raspberry and Rose Petals', 'category' => 'Classics', 'price' => 350.00, 'image' => 'book5.jpg'],
    ['barcode' => '4800000000006', 'name' => 'Wuthering Heights', 'category' => 'Classics', 'price' => 450.00, 'image' => 'book6.jpg'],
    ['barcode' => '4800000000007', 'name' => 'Crime and Punishment', 'category' => 'Classics', 'price' => 350.00, 'image' => 'book7.jpg'],
    ['barcode' => '4800000000008', 'name' => 'Anna Karenina', 'category' => 'Classics', 'price' => 350.00, 'image' => 'book8.jpg'],
    ['barcode' => '4800000000009', 'name' => 'Great Expectations', 'category' => 'Classics', 'price' => 150.00, 'image' => 'book9.jpg'],
    ['barcode' => '4800000000010', 'name' => 'Moby-Dick', 'category' => 'Classics', 'price' => 200.00, 'image' => 'book10.jpg'],
    ['barcode' => '4800000000011', 'name' => 'The Catcher in the Rye', 'category' => 'Classics', 'price' => 300.00, 'image' => 'book11.jpg'],
    ['barcode' => '4800000000012', 'name' => 'Frankenstein', 'category' => 'Classics', 'price' => 250.00, 'image' => 'book12.jpg'],

    // Fantasy
    ['barcode' => '4800000000013', 'name' => 'The Hobbit', 'category' => 'Fantasy', 'price' => 250.00, 'image' => 'book13.jpg'],
    ['barcode' => '4800000000014', 'name' => 'The Fellowship of the Ring', 'category' => 'Fantasy', 'price' => 200.00, 'image' => 'book14.jpg'],
    ['barcode' => '4800000000015', 'name' => 'A Game of Thrones', 'category' => 'Fantasy', 'price' => 350.00, 'image' => 'book15.jpg'],
    ['barcode' => '4800000000016', 'name' => 'The Name of the Wind', 'category' => 'Fantasy', 'price' => 350.00, 'image' => 'book16.jpg'],
    ['barcode' => '4800000000017', 'name' => 'Mistborn: The Final Empire', 'category' => 'Fantasy', 'price' => 350.00, 'image' => 'book17.jpg'],
    ['barcode' => '4800000000018', 'name' => 'The Lion, The Witch and The Wardrobe', 'category' => 'Fantasy', 'price' => 450.00, 'image' => 'book18.jpg'],
    ['barcode' => '4800000000019', 'name' => 'Harry Potter and the Sorcerer\'s Stone', 'category' => 'Fantasy', 'price' => 350.00, 'image' => 'book19.jpg'],
    ['barcode' => '4800000000020', 'name' => 'The Way of Kings', 'category' => 'Fantasy', 'price' => 350.00, 'image' => 'book20.jpg'],
    ['barcode' => '4800000000021', 'name' => 'Eragon', 'category' => 'Fantasy', 'price' => 150.00, 'image' => 'book21.jpg'],
    ['barcode' => '4800000000022', 'name' => 'The Golden Compass', 'category' => 'Fantasy', 'price' => 200.00, 'image' => 'book22.jpg'],
    ['barcode' => '4800000000023', 'name' => 'Circe', 'category' => 'Fantasy', 'price' => 300.00, 'image' => 'book23.jpg'],
    ['barcode' => '4800000000024', 'name' => 'The Night Circus', 'category' => 'Fantasy', 'price' => 250.00, 'image' => 'book24.jpg'],

    // Literature
    ['barcode' => '4800000000025', 'name' => 'One Hundred Years of Solitude', 'category' => 'Literature', 'price' => 250.00, 'image' => 'book25.jpg'],
    ['barcode' => '4800000000026', 'name' => 'Beloved', 'category' => 'Literature', 'price' => 200.00, 'image' => 'book26.jpg'],
    ['barcode' => '4800000000027', 'name' => 'The Kite Runner', 'category' => 'Literature', 'price' => 350.00, 'image' => 'book27.jpg'],
    ['barcode' => '4800000000028', 'name' => 'Norwegian Wood', 'category' => 'Literature', 'price' => 350.00, 'image' => 'book28.jpg'],
    ['barcode' => '4800000000029', 'name' => 'The Book Thief', 'category' => 'Literature', 'price' => 350.00, 'image' => 'book29.jpg'],
    ['barcode' => '4800000000030', 'name' => 'Life of Pi', 'category' => 'Literature', 'price' => 450.00, 'image' => 'book30.jpg'],
    ['barcode' => '4800000000031', 'name' => 'The Alchemist', 'category' => 'Literature', 'price' => 350.00, 'image' => 'book31.jpg'],
    ['barcode' => '4800000000032', 'name' => 'Never Let Me Go', 'category' => 'Literature', 'price' => 350.00, 'image' => 'book32.jpg'],
    ['barcode' => '4800000000033', 'name' => 'The Remains of the Day', 'category' => 'Literature', 'price' => 150.00, 'image' => 'book33.jpg'],
    ['barcode' => '4800000000034', 'name' => 'Middlesex', 'category' => 'Literature', 'price' => 200.00, 'image' => 'book34.jpg'],
    ['barcode' => '4800000000035', 'name' => 'The God of Small Things', 'category' => 'Literature', 'price' => 300.00, 'image' => 'book35.jpg'],
    ['barcode' => '4800000000036', 'name' => 'A Thousand Splendid Suns', 'category' => 'Literature', 'price' => 250.00, 'image' => 'book36.jpg'],

    // Thriller
    ['barcode' => '4800000000037', 'name' => 'Gone Girl', 'category' => 'Thriller', 'price' => 250.00, 'image' => 'book37.jpg'],
    ['barcode' => '4800000000038', 'name' => 'The Girl with the Dragon Tattoo', 'category' => 'Thriller', 'price' => 200.00, 'image' => 'book38.jpg'],
    ['barcode' => '4800000000039', 'name' => 'And Then There Were None', 'category' => 'Thriller', 'price' => 350.00, 'image' => 'book39.jpg'],
    ['barcode' => '4800000000040', 'name' => 'The Silent Patient', 'category' => 'Thriller', 'price' => 350.00, 'image' => 'book40.jpg'],
    ['barcode' => '4800000000041', 'name' => 'The Da Vinci Code', 'category' => 'Thriller', 'price' => 350.00, 'image' => 'book41.jpg'],
    ['barcode' => '4800000000042', 'name' => 'Sharp Objects', 'category' => 'Thriller', 'price' => 450.00, 'image' => 'book42.jpg'],
    ['barcode' => '4800000000043', 'name' => 'The Girl on the Train', 'category' => 'Thriller', 'price' => 350.00, 'image' => 'book43.jpg'],
    ['barcode' => '4800000000044', 'name' => 'Murder on the Orient Express', 'category' => 'Thriller', 'price' => 350.00, 'image' => 'book44.jpg'],
    ['barcode' => '4800000000045', 'name' => 'In the Woods', 'category' => 'Thriller', 'price' => 150.00, 'image' => 'book45.jpg'],
    ['barcode' => '4800000000046', 'name' => 'The Big Sleep', 'category' => 'Thriller', 'price' => 200.00, 'image' => 'book46.jpg'],
    ['barcode' => '4800000000047', 'name' => 'Big Little Lies', 'category' => 'Thriller', 'price' => 300.00, 'image' => 'book47.jpg'],
    ['barcode' => '4800000000048', 'name' => 'The Silence of the Lambs', 'category' => 'Thriller', 'price' => 250.00, 'image' => 'book48.jpg'],

    // Science Fiction
    ['barcode' => '4800000000049', 'name' => 'Dune', 'category' => 'Science Fiction', 'price' => 350.00, 'image' => 'book49.jpg'],
    ['barcode' => '4800000000050', 'name' => 'Ender\'s Game', 'category' => 'Science Fiction', 'price' => 250.00, 'image' => 'book50.jpg'],
    ['barcode' => '4800000000051', 'name' => 'The Hitchhiker\'s Guide to the Galaxy', 'category' => 'Science Fiction', 'price' => 200.00, 'image' => 'book51.jpg'],
    ['barcode' => '4800000000052', 'name' => 'Brave New World', 'category' => 'Science Fiction', 'price' => 250.00, 'image' => 'book52.jpg'],
    ['barcode' => '4800000000053', 'name' => 'Fahrenheit 451', 'category' => 'Science Fiction', 'price' => 200.00, 'image' => 'book53.jpg'],
    ['barcode' => '4800000000054', 'name' => 'The Martian', 'category' => 'Science Fiction', 'price' => 350.00, 'image' => 'book54.jpg'],
    ['barcode' => '4800000000055', 'name' => 'Neuromancer', 'category' => 'Science Fiction', 'price' => 300.00, 'image' => 'book55.jpg'],
    ['barcode' => '4800000000056', 'name' => 'Foundation', 'category' => 'Science Fiction', 'price' => 300.00, 'image' => 'book56.jpg'],
    ['barcode' => '4800000000057', 'name' => 'The Left Hand of Darkness', 'category' => 'Science Fiction', 'price' => 250.00, 'image' => 'book57.jpg'],
    ['barcode' => '4800000000058', 'name' => 'Do Androids Dream of Electric Sheep?', 'category' => 'Science Fiction', 'price' => 200.00, 'image' => 'book58.jpg'],
    ['barcode' => '4800000000059', 'name' => 'Project Hail Mary', 'category' => 'Science Fiction', 'price' => 450.00, 'image' => 'book59.jpg'],
    ['barcode' => '4800000000060', 'name' => 'The Time Machine', 'category' => 'Science Fiction', 'price' => 150.00, 'image' => 'book60.jpg'],
];
