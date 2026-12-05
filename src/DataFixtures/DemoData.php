<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\DataFixtures;

/**
 * The curated data of the demo: a Swiss supplier of tools, site equipment and workwear for the building trade. The
 * fixtures combine these lists with a seeded random generator, so every load gives the same companies, products and
 * orders; only the dates move along with the day of loading.
 */
final class DemoData
{
    /** The password of every demo user. */
    public const PASSWORD = 'demo';

    /**
     * username => [full name, roles, pilot, enabled].
     *
     * @var array<string, array{string, list<string>, bool, bool}>
     */
    public const USERS = [
        'anna'   => ['Anna Meier', ['ROLE_SUPER_ADMIN'], true, true],
        'marco'  => ['Marco Bernasconi', ['ROLE_SALES'], false, true],
        'sophie' => ['Sophie Rochat', ['ROLE_SALES'], false, true],
        'petra'  => ['Petra Schneider', ['ROLE_ACCOUNTING'], false, true],
        'lukas'  => ['Lukas Brunner', ['ROLE_CATALOG'], false, true],
        'nina'   => ['Nina Keller', ['ROLE_SALES'], false, false],
    ];

    /**
     * Sections with their color and categories (name => color).
     *
     * @var array<string, array{string, array<string, string>}>
     */
    public const CATEGORIES = [
        'Tools' => ['#0B8C78', [
            'Power tools' => '#0B8C78',
            'Hand tools'  => '#08705F',
            'Measuring'   => '#2A8C9E',
        ]],
        'Construction site' => ['#1D4E89', [
            'Scaffolding and ladders' => '#1D4E89',
            'Building materials'      => '#5B5D68',
            'Site equipment'          => '#3A6EA5',
        ]],
        'Safety and workwear' => ['#B45309', [
            'Protective equipment' => '#B45309',
            'Workwear'             => '#9B2C2C',
        ]],
    ];

    /**
     * SKU => [name, category, list price in CHF, unit, description].
     *
     * @var array<string, array{string, string, string, string, string}>
     */
    public const PRODUCTS = [
        'SKU-1104' => ['Cordless drill 18 V', 'Power tools', '249.00', 'pc', 'Two-speed drill driver with 60 Nm, LED light and belt clip. Battery and charger sold separately.'],
        'SKU-1108' => ['Hammer drill SDS-plus', 'Power tools', '389.00', 'pc', 'Drills, chisels and screws; 2.7 J impact energy for concrete up to 26 mm.'],
        'SKU-1112' => ['Angle grinder 125 mm', 'Power tools', '159.00', 'pc', '1,100 W with restart protection and quick-change guard.'],
        'SKU-1120' => ['Circular saw 190 mm', 'Power tools', '299.00', 'pc', '1,600 W, cutting depth 66 mm, with guide rail adapter.'],
        'SKU-1126' => ['Jigsaw', 'Power tools', '189.00', 'pc', 'Pendulum action in four steps, tool-free blade change.'],
        'SKU-1131' => ['Demolition hammer 10 kg', 'Power tools', '749.00', 'pc', 'For tiles, screed and masonry; vibration-damped handle.'],
        'SKU-1137' => ['Impact driver 18 V', 'Power tools', '219.00', 'pc', '180 Nm, three speeds, compact head for tight spots.'],
        'SKU-1142' => ['Battery pack 18 V 5.0 Ah', 'Power tools', '119.00', 'pc', 'Fits all 18 V tools of the range, with charge indicator.'],
        'SKU-1143' => ['Fast charger 18 V', 'Power tools', '69.00', 'pc', 'Charges a 5.0 Ah battery in 45 minutes.'],
        'SKU-2201' => ['Claw hammer 600 g', 'Hand tools', '29.90', 'pc', 'Steel shaft with anti-vibration grip.'],
        'SKU-2208' => ['Spirit level 120 cm', 'Hand tools', '64.00', 'pc', 'Aluminium profile with three vials, accuracy 0.5 mm/m.'],
        'SKU-2215' => ['Screwdriver set, 12 pieces', 'Hand tools', '49.50', 'set', 'Slotted, Phillips and Torx, insulated up to 1,000 V.'],
        'SKU-2222' => ['Pipe wrench 2"', 'Hand tools', '54.00', 'pc', 'Chrome vanadium, self-locking jaws.'],
        'SKU-2230' => ['Utility knife with blades', 'Hand tools', '18.90', 'pc', 'Retractable blade, ten spare blades in the handle.'],
        'SKU-2236' => ['Bolt cutter 750 mm', 'Hand tools', '89.00', 'pc', 'Cuts rebar and bolts up to 10 mm.'],
        'SKU-2241' => ['Trowel set', 'Hand tools', '39.00', 'set', 'Bricklayer\'s, pointing and finishing trowel.'],
        'SKU-2249' => ['Tool case, 120 pieces', 'Hand tools', '279.00', 'set', 'Sockets, keys, pliers and screwdrivers in a rugged case.'],
        'SKU-3310' => ['Laser level', 'Measuring', '389.00', 'pc', 'Cross-line laser with green beam, range 30 m, self-levelling.'],
        'SKU-3314' => ['Rotary laser', 'Measuring', '1290.00', 'pc', 'For levelling outdoors, range 600 m with the receiver.'],
        'SKU-3318' => ['Laser distance meter 80 m', 'Measuring', '159.00', 'pc', 'Area, volume and Pythagoras; Bluetooth to the app.'],
        'SKU-3322' => ['Measuring tape 8 m', 'Measuring', '19.90', 'pc', 'Rubber-coated case, magnetic hook.'],
        'SKU-3325' => ['Folding rule 2 m', 'Measuring', '12.50', 'pc', 'Wood, ten links, both sides marked.'],
        'SKU-3331' => ['Moisture meter', 'Measuring', '129.00', 'pc', 'For wood, screed and plaster, with material curves.'],
        'SKU-3336' => ['Tripod for lasers', 'Measuring', '89.00', 'pc', 'Extends from 0.7 to 1.8 m, 5/8" thread.'],
        'SKU-0907' => ['Scaffolding set', 'Scaffolding and ladders', '3948.00', 'set', 'Frame scaffold for façades, 60 m², with decks, toe boards and base plates.'],
        'SKU-0912' => ['Mobile scaffold tower 6 m', 'Scaffolding and ladders', '2480.00', 'pc', 'Aluminium, platform 2.0 x 0.75 m, with outriggers.'],
        'SKU-0918' => ['Aluminium ladder 3 x 9 rungs', 'Scaffolding and ladders', '389.00', 'pc', 'Usable as a lean-to, step or extension ladder.'],
        'SKU-0921' => ['Step ladder, 6 steps', 'Scaffolding and ladders', '149.00', 'pc', 'With tool tray and safety bracket.'],
        'SKU-0925' => ['Trestles, pair', 'Scaffolding and ladders', '129.00', 'pair', 'Adjustable height, up to 300 kg.'],
        'SKU-0930' => ['Guardrail set', 'Scaffolding and ladders', '690.00', 'set', 'Side protection for flat roofs, 10 m.'],
        'SKU-0934' => ['Scaffold planks, 10 pieces', 'Scaffolding and ladders', '420.00', 'set', 'Spruce, 3 m, with steel end caps.'],
        'SKU-4402' => ['Cement CEM II 25 kg', 'Building materials', '14.80', 'bag', 'Portland composite cement for concrete and mortar.'],
        'SKU-4405' => ['Masonry mortar 30 kg', 'Building materials', '12.40', 'bag', 'Ready mixed, just add water.'],
        'SKU-4411' => ['Tile adhesive, flexible, 25 kg', 'Building materials', '32.50', 'bag', 'For floor heating and outdoors, C2TE S1.'],
        'SKU-4418' => ['Concrete screws 7.5 x 100, box of 100', 'Building materials', '46.00', 'box', 'Galvanised, for concrete and masonry without plugs.'],
        'SKU-4422' => ['Wall plugs 8 mm, box of 200', 'Building materials', '24.50', 'box', 'Nylon universal plugs.'],
        'SKU-4427' => ['Assembly foam 750 ml', 'Building materials', '11.90', 'pc', 'For door frames and windows, low expansion.'],
        'SKU-4431' => ['Silicone sealant, white', 'Building materials', '9.80', 'pc', 'For bathrooms and kitchens, mould resistant.'],
        'SKU-4436' => ['Construction adhesive 290 ml', 'Building materials', '8.90', 'pc', 'Bonds wood, metal and stone, also on damp surfaces.'],
        'SKU-5501' => ['Wheelbarrow 100 l', 'Site equipment', '129.00', 'pc', 'Galvanised tub, puncture-proof tyre.'],
        'SKU-5507' => ['Concrete mixer 160 l', 'Site equipment', '649.00', 'pc', '650 W, on wheels, for 2 bags of cement per batch.'],
        'SKU-5512' => ['Site light LED 50 W', 'Site equipment', '89.00', 'pc', '5,000 lm, IP65, with stand.'],
        'SKU-5516' => ['Generator 3 kW', 'Site equipment', '1190.00', 'pc', 'Petrol, two sockets 230 V, runs 10 hours on a tank.'],
        'SKU-5520' => ['Construction fence panel', 'Site equipment', '79.00', 'pc', '3.5 x 2 m, with concrete foot and clamp.'],
        'SKU-5524' => ['Cable reel 40 m', 'Site equipment', '119.00', 'pc', 'Rubber cable, four sockets, thermal cut-out.'],
        'SKU-5529' => ['Mortar tub 90 l', 'Site equipment', '24.90', 'pc', 'Frost-proof plastic.'],
        'SKU-5533' => ['Barrier tape, red and white, 500 m', 'Site equipment', '19.50', 'roll', 'For cordoning off building sites.'],
        'SKU-6602' => ['Safety helmet', 'Protective equipment', '29.00', 'pc', 'EN 397, ratchet adjustment, ventilated.'],
        'SKU-6606' => ['Safety goggles', 'Protective equipment', '12.90', 'pc', 'Anti-fog, fit over glasses.'],
        'SKU-6610' => ['Ear defenders', 'Protective equipment', '34.00', 'pc', 'SNR 30 dB, foldable.'],
        'SKU-6614' => ['FFP2 masks, box of 20', 'Protective equipment', '24.00', 'box', 'With valve, for dust from drilling and grinding.'],
        'SKU-6619' => ['Cut-resistant gloves, pair', 'Protective equipment', '14.50', 'pair', 'Cut level C, nitrile coated.'],
        'SKU-6623' => ['Fall arrest harness', 'Protective equipment', '189.00', 'pc', 'With lanyard and energy absorber, EN 361.'],
        'SKU-6627' => ['First aid kit for sites', 'Protective equipment', '79.00', 'pc', 'DIN 13157, in a wall-mountable case.'],
        'SKU-6631' => ['Knee pads, pair', 'Protective equipment', '32.00', 'pair', 'Gel cushions, for tilers and floor layers.'],
        'SKU-7701' => ['Safety boots S3, pair', 'Workwear', '149.00', 'pair', 'Steel toe cap, waterproof, sizes 38 to 48.'],
        'SKU-7705' => ['High-visibility vest', 'Workwear', '14.90', 'pc', 'EN ISO 20471 class 2.'],
        'SKU-7709' => ['Work trousers', 'Workwear', '79.00', 'pc', 'Knee pad pockets, reinforced seat.'],
        'SKU-7714' => ['Softshell jacket', 'Workwear', '119.00', 'pc', 'Windproof and water-repellent.'],
        'SKU-7718' => ['Rain jacket', 'Workwear', '99.00', 'pc', 'Taped seams, hood in the collar.'],
        'SKU-7722' => ['Thermal gloves, pair', 'Workwear', '19.90', 'pair', 'Lined, for winter on the building site.'],
    ];

    /**
     * Product => the accessories a salesperson offers with it.
     *
     * @var array<string, list<string>>
     */
    public const ACCESSORIES = [
        'SKU-1104' => ['SKU-1142', 'SKU-1143'],
        'SKU-1137' => ['SKU-1142', 'SKU-1143'],
        'SKU-1108' => ['SKU-6606', 'SKU-6614'],
        'SKU-1112' => ['SKU-6606', 'SKU-6610'],
        'SKU-1131' => ['SKU-6610', 'SKU-6614'],
        'SKU-3310' => ['SKU-3336'],
        'SKU-3314' => ['SKU-3336'],
        'SKU-0907' => ['SKU-0930', 'SKU-0934'],
        'SKU-0912' => ['SKU-0930'],
        'SKU-5507' => ['SKU-5501', 'SKU-5529', 'SKU-4402'],
        'SKU-5516' => ['SKU-5524', 'SKU-5512'],
        'SKU-6623' => ['SKU-6602'],
        'SKU-7701' => ['SKU-6631'],
    ];

    /** Products that are no longer sold. */
    public const INACTIVE = ['SKU-1126', 'SKU-7722'];

    /** Products that are running out (stock below Product::LOW_STOCK). */
    public const LOW_STOCK = ['SKU-3314', 'SKU-0912', 'SKU-6623', 'SKU-1131'];

    /**
     * The customers of the website's screenshots: name, city, payment terms (0 = prepayment).
     *
     * @var array<string, array{string, int}>
     */
    public const FEATURED_CUSTOMERS = [
        'Hofer Bau AG'          => ['Bern', 30],
        'Gasser Logistik GmbH'  => ['Chur', 30],
        'Studer Elektro AG'     => ['Thun', 0],
        'Bachmann Gartenbau'    => ['Luzern', 10],
        'Keller Druck AG'       => ['Winterthur', 30],
        'Zürcher Velowerk GmbH' => ['Zürich', 10],
        'Meyer Haustechnik AG'  => ['Basel', 0],
    ];

    /**
     * The newest orders, as the website's screenshots show them: customer, status, day (0 the day of the newest order,
     * 1 the day before ...), time, items (SKU => quantity) at list prices; #10482 has the details of the order form's
     * screenshot.
     *
     * @var array<int, array{string, string, int, string, array<string, int>}>
     */
    public const FEATURED_ORDERS = [
        10482 => ['Hofer Bau AG', 'shipped', 0, '09:14', ['SKU-0907' => 1, 'SKU-3310' => 1, 'SKU-1120' => 1, 'SKU-4418' => 4]],
        10481 => ['Gasser Logistik GmbH', 'pending', 0, '08:52', ['SKU-1108' => 2, 'SKU-1137' => 2, 'SKU-4422' => 1]],
        10480 => ['Studer Elektro AG', 'paid', 1, '17:30', ['SKU-0912' => 2, 'SKU-5516' => 2, 'SKU-1104' => 4, 'SKU-5512' => 11]],
        10479 => ['Bachmann Gartenbau', 'pending', 1, '15:02', ['SKU-1104' => 1, 'SKU-6631' => 1, 'SKU-7718' => 1]],
        10478 => ['Keller Druck AG', 'shipped', 1, '11:47', ['SKU-0918' => 3, 'SKU-2249' => 3, 'SKU-7714' => 1, 'SKU-4427' => 2]],
        10477 => ['Zürcher Velowerk GmbH', 'cancelled', 2, '16:21', ['SKU-0921' => 1, 'SKU-0934' => 1, 'SKU-4418' => 1]],
        10476 => ['Meyer Haustechnik AG', 'paid', 2, '10:05', ['SKU-0912' => 2, 'SKU-1104' => 4, 'SKU-2208' => 1, 'SKU-4405' => 1]],
    ];

    /** The number of the newest order. */
    public const LAST_ORDER_NUMBER = 10482;

    /** The orders in all, about a year of them. */
    public const ORDER_COUNT = 1284;

    public const BUSINESS_CUSTOMER_COUNT = 105;

    public const PRIVATE_CUSTOMER_COUNT = 45;

    /**
     * City => [postal code, language].
     *
     * @var array<string, array{string, string}>
     */
    public const CITIES = [
        'Zürich'     => ['8004', 'de'], 'Bern' => ['3011', 'de'], 'Basel' => ['4051', 'de'], 'Luzern' => ['6003', 'de'],
        'St. Gallen' => ['9000', 'de'], 'Winterthur' => ['8400', 'de'], 'Aarau' => ['5000', 'de'], 'Zug' => ['6300', 'de'],
        'Chur'       => ['7000', 'de'], 'Thun' => ['3600', 'de'], 'Biel/Bienne' => ['2502', 'de'], 'Schaffhausen' => ['8200', 'de'],
        'Solothurn'  => ['4500', 'de'], 'Frauenfeld' => ['8500', 'de'], 'Baden' => ['5400', 'de'], 'Olten' => ['4600', 'de'],
        'Uster'      => ['8610', 'de'], 'Rapperswil' => ['8640', 'de'], 'Wil' => ['9500', 'de'], 'Burgdorf' => ['3400', 'de'],
        'Lausanne'   => ['1003', 'fr'], 'Genève' => ['1201', 'fr'], 'Fribourg' => ['1700', 'fr'], 'Neuchâtel' => ['2000', 'fr'],
        'Sion'       => ['1950', 'fr'], 'Yverdon-les-Bains' => ['1400', 'fr'], 'Lugano' => ['6900', 'it'], 'Bellinzona' => ['6500', 'it'],
    ];

    /** @var list<string> */
    public const STREETS = [
        'Bahnhofstrasse', 'Hauptstrasse', 'Dorfstrasse', 'Industriestrasse', 'Gewerbestrasse', 'Seestrasse', 'Bernstrasse',
        'Werkstrasse', 'Feldstrasse', 'Kirchweg', 'Schulhausstrasse', 'Poststrasse', 'Mühlegasse', 'Lindenweg', 'Gartenstrasse',
        'Rosenweg', 'Bachstrasse', 'Sonnenbergstrasse', 'Ringstrasse', 'Fabrikstrasse',
    ];

    /** @var array<string, list<string>> */
    public const STREETS_BY_LANGUAGE = [
        'fr' => ['Rue de la Gare', 'Avenue de la Paix', 'Chemin des Vignes', 'Rue du Centre', 'Route de Berne', 'Rue de l\'Industrie'],
        'it' => ['Via Cantonale', 'Via San Gottardo', 'Via ai Monti', 'Via della Posta', 'Corso Elvezia'],
    ];

    /** @var list<string> */
    public const SURNAMES = [
        'Müller', 'Meier', 'Schmid', 'Keller', 'Weber', 'Huber', 'Schneider', 'Steiner', 'Fischer', 'Gerber', 'Brunner',
        'Baumann', 'Frei', 'Zimmermann', 'Moser', 'Widmer', 'Wyss', 'Graf', 'Roth', 'Suter', 'Baumgartner', 'Bühler',
        'Kälin', 'Lüthi', 'Marti', 'Kunz', 'Bucher', 'Kaufmann', 'Ammann', 'Wenger', 'Hess', 'Fuchs', 'Bösch', 'Arnold',
        'Imhof', 'Egli', 'Blaser', 'Sutter', 'Hug', 'Vogel', 'Zeller', 'Ruch', 'Lehmann', 'Schär', 'Häfliger',
    ];

    /** @var list<string> */
    public const SURNAMES_FR = ['Favre', 'Rochat', 'Chevalley', 'Monnier', 'Perret', 'Python', 'Rey', 'Bonvin', 'Dubois', 'Jaquet'];

    /** @var list<string> */
    public const SURNAMES_IT = ['Bernasconi', 'Rossi', 'Ferrari', 'Bianchi', 'Pedrazzini', 'Lepori', 'Gianini'];

    /** Trades of the companies, as they appear in their names. @var array<string, list<string>> */
    public const TRADES = [
        'de' => ['Bau', 'Holzbau', 'Elektro', 'Sanitär', 'Haustechnik', 'Gartenbau', 'Malerei', 'Bedachungen', 'Metallbau',
            'Schreinerei', 'Gipserei', 'Plattenbeläge', 'Tiefbau', 'Gerüstbau', 'Storen', 'Bodenbeläge', 'Fensterbau',
            'Hauswartungen', 'Umbau', 'Landschaftsbau'],
        'fr' => ['Construction', 'Électricité', 'Menuiserie', 'Sanitaire', 'Peinture', 'Charpente', 'Paysagisme'],
        'it' => ['Edilizia', 'Impianti', 'Pittura', 'Costruzioni', 'Giardini'],
    ];

    /** @var array<string, list<string>> */
    public const LEGAL_FORMS = [
        'de' => ['AG', 'GmbH', 'GmbH', 'AG', ''],
        'fr' => ['SA', 'Sàrl', ''],
        'it' => ['SA', 'Sagl', ''],
    ];

    /** @var list<string> */
    public const FIRST_NAMES = [
        'Anna', 'Laura', 'Sarah', 'Lea', 'Julia', 'Nina', 'Sandra', 'Monika', 'Andrea', 'Daniela', 'Claudia', 'Simone',
        'Martina', 'Sophie', 'Chiara', 'Elena', 'Valérie', 'Isabelle', 'Thomas', 'Daniel', 'Martin', 'Peter', 'Christian',
        'Stefan', 'Andreas', 'Marco', 'Lukas', 'Michael', 'Reto', 'Beat', 'Urs', 'Patrick', 'Fabian', 'Luca', 'Nicolas',
        'Pascal', 'Mario', 'Jean-Luc',
    ];

    /** Notes the staff leave on orders. @var list<string> */
    public const NOTES = [
        'Deliver to site entrance B, call the foreman on arrival.',
        'Customer collects at 7:00, have the goods ready the evening before.',
        'Partial delivery agreed, the rest follows next week.',
        'Call the site manager before delivering.',
        'Unload at the loading ramp behind the building.',
        'Invoice to the head office, not to the site.',
        'Goods were damaged in transport last time: pack carefully.',
        'Customer asked for an offer on a second set.',
    ];
}
