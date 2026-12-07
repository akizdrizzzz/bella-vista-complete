<?php
// PHOTO MAP — the one place that says which picture goes where.
// All files live in assets/images/. To change a picture, copy your file there and edit the name below.

// Photos for every unit, by unit name (the names in the "rooms" table: Room A, FR1 ...).
// The first photo of the first unit is the card picture. A unit that is not listed here uses the pictures saved for its room type.
function bv_unit_photos() {
    return array(
        "Room A" => array("room-a-1.jpg", "room-a-2.jpg", "room-a-3.jpg"),
        "Room B" => array("room-b-1.jpg", "room-b-2.jpg"),
        "Room C" => array("room-c-1.jpg", "room-c-2.jpg"),
        "FR1" => array("fr1-1.jpg", "fr1-2.jpg"),
        "FR2" => array("fr2-1.jpg", "fr2-2.jpg"),
        "FR3" => array("fr3-1.jpg", "fr3-2.jpg", "fr3-3.jpg"),
        "Event Hall" => array("function_hall1.jpg", "hall-2.jpg", "hall-3.jpg"));
}
// Page banners
function bv_hero($page) {
    $h = array("home" => "hotel-sunset.jpg", "rooms" => "rooms-hero.jpg", "extras" => "couples-spa.jpg", "transport" => "transfer-arrival.jpg",
        "gallery" => "hotel_gallery1.jpg", "about" => "about-hero.jpg", "policies" => "policies-hero.jpg", "events" => "function_hall1.jpg");
    return "/assets/images/" . (isset($h[$page]) ? $h[$page] : "about-hero.jpg");
}
