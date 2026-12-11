<?php
/**
 * Proposal package: the sell-sheet text (from the 2026 Full Packet).
 *
 * Defaults live here. Admins can change any of it on TF Quotes → Package
 * (package-settings.php); changes are saved in the 'tfqb_package_text'
 * option and merged over these defaults. Reps can't edit this text.
 *
 * A section:
 *   title   heading in the lime bar
 *   what    optional heading under the bar (module sections leave it blank:
 *           the bar already names the module)
 *   intro   paragraph(s), blank line between paragraphs
 *   notes   connection notes. type 'requires' shows unless they have every module
 *           in 'module' (comma-separated columns). type 'pair' names
 *           a catalog column: 'works' shows when that module is on the quote
 *           (or owned), 'text' shows when it isn't.
 *   groups  Key Features: [['head' => ..., 'items' => [...]], ...]
 *           A bullet ending in "{not lite}" is left out of Trash Flow Lite quotes.
 *   icon    file in assets/package/
 *   enabled false = never print this section
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Marker for bullets that don't apply to Trash Flow Lite. */
const TFQB_PKG_NOT_LITE = '{not lite}';
const TFQB_PKG_LITE_ONLY = '{lite only}';

function tfqb_package_default_sections(): array {
    return [
        'cover' => [
            'title'   => 'Prepared for',
            'what'    => '',
            'intro'   => 'Inside you will find what\'s included in your Trash Flow quote, and how each part works for your business.',
            'notes'   => [],
            'groups'  => [],
            'icon'    => '',
            'enabled' => true,
        ],
        'overview' => [
            'title'   => 'Who we are',
            'what'    => '',
            'intro'   => "Since 1985, Trash Flow has made software that saves haulers time. Our founder, George, saw haulers stuck with paper and pencil, so he started building Trash Flow at his dining room table and kept shaping it around what his customers needed. Our training team sets Trash Flow up around how you work.\n\n"
                . "- **Real people, around the clock.** Call any hour, any day of the year, and a person answers.\n"
                . "- **Waste industry know-how.** Decades in the industry, put to work for our clients.\n"
                . "- **Built for any size.** Dozens of customers or thousands.\n"
                . "- **Vermont-based.** Proud of our local roots.",
            'notes'   => [],
            'groups'  => [],
            'icon'    => '',
            'enabled' => true,
        ],
        'trashflow' => [
            'title'   => 'Trash Flow',
            'what'    => '',
            'intro'   => 'Trash Flow is an all-in-one program for managing customer accounts, billing and reports. Start with the modules your business needs, and add more any time.',
            'notes'   => [
                ['type' => 'text', 'module' => '', 'text' => 'Trash Flow is flexible enough to fit the way you run your business, and it’s built to grow with you.', 'works' => ''],
            ],
            'groups'  => [
                ['head' => 'Customer Management', 'items' => [
                    'Manage all of your customer accounts in one place',
                    'Set each account’s rates and billing frequency, and keep notes on file',
                    'Organize customers by geographic region, billing frequency and more',
                    'Manage as many customers as you need ' . TFQB_PKG_NOT_LITE,
                    'Manage up to 600 customers ' . TFQB_PKG_LITE_ONLY,
                ]],
                ['head' => 'Billing', 'items' => [
                    'Bill large groups of customers at once',
                    'Print postcard bills, statements and invoices',
                    'Bill a customer by route, billing frequency and more',
                    'Set billing and payment options for each customer',
                    '*Add TrashBilling.com to email bills and take payments online*',
                ]],
                ['head' => 'Financials', 'items' => [
                    'Every payment is recorded in the customer’s payment history',
                    'Run accounts receivable, tax filing and financial reports',
                    'Create deposit slips',
                ]],
            ],
            'icon'    => 'icon-trashflow.svg',
            'enabled' => true,
        ],
        'advanced_billing' => [
            'title'   => 'Advanced Billing',
            'what'    => '',
            'intro'   => 'Advanced Billing enhances Trash Flow for haulers who need greater control over billing, payments, and operational tracking.',
            'notes'   => [
                ['type' => 'pair', 'module' => 'alic_con_tracking',
                 'text' => 'Pair Advanced Billing with Container Tracking for comprehensive container operations management.',
                 'works' => 'Works with your Container Tracking for comprehensive container operations management.'],
            ],
            'groups'  => [
                ['head' => 'Billing & Payments', 'items' => [
                    'Access variable rate billing: bill by size, rental time, weight, or quantity',
                    'Search by invoice number',
                    'Allocate payments to specific invoices',
                ]],
                ['head' => 'Tracking & Reporting', 'items' => [
                    'Access complete customer profiles with detailed event activity',
                    'Detailed activity and history of changes made to customer accounts',
                ]],
                ['head' => 'Work Orders & Dispatch', 'items' => [
                    'Create basic work orders and run reports',
                    'Assign work orders to trucks and drivers',
                    'Search by work order number',
                ]],
            ],
            'icon'    => 'icon-advanced-billing.svg',
            'enabled' => true,
        ],
        'payment_processing' => [
            'title'   => 'Trash Billing Payment Processing',
            'what'    => 'Easily process customer payments',
            'intro'   => "Trash Billing is the industry leading waste hauling payment processing system, used by over 1,000 haulers nationwide.\n\nSave time and money with a payment service built into Trash Flow that streamlines your billing, payment processing and business growth. Your customers benefit too: the customer portal makes managing their accounts, paying their bill and signing up for autopay easy.",
            'notes'   => [],
            'groups'  => [
                ['head' => 'Payments and Notices', 'items' => [
                    'Funds are in your bank and available within 3 business days',
                    'Payments are automatically posted to the proper accounts in Trash Flow, making the process both fast and accurate',
                    'Customers receive a confirmation email when a draft or charge is made',
                    'You and your customers are notified if a payment does not go through',
                ]],
                ['head' => 'Customer Payment Options', 'items' => [
                    'Offer automatic payments: charge credit cards or bank accounts automatically',
                    'Offer online payments to your customers at TrashBilling.com',
                    'Accept direct draft from U.S. checking or savings accounts (E-Check or ACH), and save more with our Cash Discounts feature',
                    'Accept credit and debit cards (Visa, Mastercard, Discover and American Express)',
                ]],
                ['head' => 'Optional Check Processing', 'items' => [
                    'Electronically receive and process bank checks (RPPS)',
                    'Process scanned checks: save trips to the bank and speed up payments',
                ]],
                ['head' => 'Customer Portal (turn on the features you want)', 'items' => [
                    'Customers see their accounts in English or Spanish',
                    'Make payments on the web',
                    'Sign up for Auto-Pay or change Auto-Pay information',
                    'See their account balance and update their email address',
                    'See their last 6 months’ financial history',
                    'Sign up for email billing',
                ]],
                ['head' => 'Email Bills and Messaging', 'items' => [
                    'Send email bills to your customers, individually or as part of your regular billing',
                    'Easily and securely send customer account information and notifications',
                    'Notify customers of route changes or delays directly with bulk messaging, instead of hoping they see a social media post',
                    'All you need is Trash Flow and an internet connection, with no need for your own website',
                    'Communication is handled securely over the internet',
                    'Email bills go through our email system, so they don’t overload your own email or clog your inbox',
                ]],
                ['head' => 'Security', 'items' => [
                    'All emails come from our email system (NetComm@TrashBilling.com)',
                    'We work with major email providers to keep this an accepted address, staying current with new email identification standards',
                    'When customers sign up for email billing, their address is tested to make sure they receive your bills',
                ]],
            ],
            'icon'    => 'icon-trashbilling.svg',
            'enabled' => true,
        ],
        'routing' => [
            'title'   => 'Routing',
            'what'    => '',
            'intro'   => 'Routing pulls customer information from your Trash Flow database to assist in creating, editing, and managing daily routing operations.',
            'notes'   => [],
            'groups'  => [
                ['head' => 'Route Assignment', 'items' => [
                    'Add new customers to routes during data entry',
                    'Get route placement recommendations for new customers on streets with existing stops',
                    'Assign customers to multiple routes',
                ]],
                ['head' => 'Route Management', 'items' => [
                    'Work with multiple routes simultaneously',
                    'Easily reorder routes by street, city/street, or customer name',
                    'Combine different service frequencies (daily, weekly, per-pick, etc.) on the same route',
                    'Label routes by service type (waste, recycling, etc.)',
                ]],
                ['head' => 'Driver Assistance', 'items' => [
                    'Print route sheets with customer-specific notes',
                    'Add driver instructions: service interruptions, container locations, and special requests',
                    'Flag new customers on routes for driver awareness',
                ]],
                ['head' => 'Route Tracking', 'items' => [
                    'View customers organized by route',
                    'Identify un-routed customers to prevent service gaps',
                    'Track route profitability by day',
                    'View total stops per route by day',
                ]],
            ],
            'icon'    => 'icon-routing.svg',
            'enabled' => true,
        ],
        'container_tracking' => [
            'title'   => 'Container Tracking',
            'what'    => '',
            'intro'   => 'Container Tracking is built to manage container inventory and provide the versatile billing capabilities needed to provide roll-offs, carts/totes, dumpsters, compactors and other container services. Container Tracking also provides access to the Dispatch feature, which allows you to create work orders to direct drivers to drop off, pick up, and service containers as needed. When paired with TeleRoute, work orders can be assigned and sent directly to drivers so they can update the work orders in real time as they complete them. Container Tracking will help you streamline your daily processes and maximize your profits!',
            'notes'   => [
                ['type' => 'pair', 'module' => 'alic_com_billing',
                 'text' => 'Pair Container Tracking with Advanced Billing for comprehensive container operations management.',
                 'works' => 'Works with your Advanced Billing for comprehensive container operations management.'],
            ],
            'groups'  => [
                ['head' => 'Container Inventory', 'items' => [
                    'Store important container details like name, cost, notes and type',
                    'Track location and history',
                    'Search for containers by name or location',
                    'See actual and estimated availability across multiple yards, through comprehensive reports',
                ]],
                ['head' => 'Enhanced Billing Capabilities', 'items' => [
                    'Set customer and container specific fees for drop-off, pickup, rental, weight, and oversized containers',
                    'Bill by container placement',
                    'Set multiple containers to be billed to a master account',
                ]],
                ['head' => 'Dispatch Work Orders', 'items' => [
                    'Create work orders to drop off, pick up, or service containers',
                    'Easily assign work orders to specific drivers',
                ]],
                ['head' => 'Integration', 'items' => [
                    'Integrates seamlessly with Dispatch, TeleRoute, Billing and Routing',
                ]],
            ],
            'icon'    => 'icon-container-tracking.svg',
            'enabled' => true,
        ],
        'material_tracking' => [
            'title'   => 'Material Tracking',
            'what'    => '',
            'intro'   => 'Material Tracking gives you a complete system to record, track, and report on materials, providing visibility into inventory flow, costs, and revenue for better business decisions. This module is built for landfill operators who need to keep detailed information about materials going in and out of their location.',
            'notes'   => [
                ['type' => 'pair', 'module' => 'alic_com_billing',
                 'text' => 'Add Advanced Billing for comprehensive financial reporting.',
                 'works' => 'Works with your Advanced Billing for comprehensive financial reporting.'],
            ],
            'groups'  => [
                ['head' => '', 'items' => [
                    'Record material type, weight, quantity, volume and more',
                    'Track inbound and outbound materials',
                    'Manage inventory across material types',
                    'Monitor material costs and revenue',
                    'Report by material type, destination, truck and more',
                ]],
            ],
            'icon'    => 'icon-material-tracking.svg',
            'enabled' => true,
        ],
        'tipticket' => [
            'title'   => 'TipTicket',
            'what'    => '',
            'intro'   => 'TipTicket is built to manage landfills, transfer stations, and scale houses. It manages billing and ticketing, links to scales, tracks trucks in the yard, and records materials. TipTicket boasts ease of use and integration with the rest of Trash Flow to help operate your business more efficiently.',
            'notes'   => [],
            'groups'  => [
                ['head' => 'Easy to Operate', 'items' => [
                    'Weigh, charge & bill from one screen',
                    'Take payment immediately or apply charges to customer accounts',
                    'Easily pull up customer accounts using vehicle IDs',
                    'Track “cash customer” transactions',
                    'Store tare weights per truck',
                    'Allows multi-pass operations',
                    'Allows credit/debit card payments',
                ]],
                ['head' => 'Detailed Tickets', 'items' => [
                    'Display cash tendered / change due on tickets',
                    'Easily edit, void and reprint tickets',
                    'Mark tickets as “reprints”',
                ]],
                ['head' => 'Links to Scales', 'items' => [
                    'Connects to scales from every major manufacturer',
                    'Trash Flow’s customer success team will assist with the setup process',
                ]],
                ['head' => 'Connect to Scale Houses Remotely', 'items' => [
                    'Connect separate locations',
                    'Transfer information via modem, flash drive or internet',
                ]],
            ],
            'icon'    => 'icon-tipticket.svg',
            'enabled' => true,
        ],
        'offsite_backup' => [
            'title'   => 'Offsite Backup',
            'what'    => '',
            'intro'   => 'Offsite Backup (OSBU) is a tool that works with Trash Flow to automate data backups on a regular basis. It can be set to back up your data every day or at an interval of your choice. OSBU eliminates the need to do manual backups regularly, which can be easily forgotten. By automating your backups, you are investing in the security of your data and your business.',
            'notes'   => [],
            'groups'  => [
                ['head' => '', 'items' => [
                    'Offsite Backup: back up your data on the schedule you set or with one click, make a quick safety backup before big changes like billing, and restore an earlier backup if you ever need to',
                ]],
            ],
            'icon'    => 'icon-offsite-backup.svg',
            'enabled' => true,
        ],
        'cloud' => [
            'title'   => 'Cloud Database',
            'what'    => '',
            'intro'   => 'The Cloud Database feature stores all of your data on our secure cloud servers instead of locally on individual computers. Data is backed up every day, so you can have peace of mind that your data is secure. By storing your data on our secure cloud servers, you never have to worry about a computer crash devastating your business. Cloud Database also lets you work remotely from any location with a secure internet connection.',
            'notes'   => [],
            'groups'  => [
                ['head' => 'Access Remotely', 'items' => [
                    'Access your database from anywhere',
                    'Work remotely or while traveling',
                    'Multiple users can access the same live database',
                    'Ideal for operations that have multiple locations',
                ]],
                ['head' => 'Data Security', 'items' => [
                    'Data servers are backed up daily',
                    'Backups are copied in multiple locations',
                    'Eliminates the need for manual backups',
                ]],
                ['head' => 'Easy Setup', 'items' => [
                    'No additional VPN or firewall required',
                    'Activated remotely',
                ]],
            ],
            'icon'    => 'icon-cloud.svg',
            'enabled' => true,
        ],
        'avs' => [
            'title'   => 'Address Verification Service',
            'what'    => '',
            'intro'   => "AVS helps to eliminate billing and routing errors by verifying physical and billing addresses. It will also suggest the correct address format.\n\n"
                . 'AVS allows you to view your routes and customer locations on a map, which can help you spot driver overlaps and adjust routes to be more efficient. This can save time and fuel costs. Having map visuals also makes it easy to assign new customers to the most logical route.',
            'notes'   => [],
            'groups'  => [
                ['head' => 'View Map Visuals', 'items' => [
                    'View single or multiple routes on a map to spot overlaps',
                    'View and adjust precise customer locations on a map',
                    'View work order locations (with dispatch)',
                ]],
                ['head' => 'Verify Addresses', 'items' => [
                    'Confirms and suggests correct addresses',
                    'Avoid routing and billing errors',
                    'Determine and correct un-verified addresses by running reports',
                ]],
            ],
            'icon'    => 'icon-avs.svg',
            'enabled' => true,
        ],
        'teleroute' => [
            'title'   => 'TeleRoute',
            'what'    => '',
            'intro'   => 'TeleRoute upgrades Trash Flow\'s Routing module with mobile route sheets and advanced route management tools. Drivers can mark stops as picked up and even make notes of extras so the office can add additional charges.',
            'notes'   => [
                ['type' => 'requires', 'module' => 'alic_routing,alic_avs', 'text' => 'Routing and AVS required for TeleRoute.', 'works' => ''],
                ['type' => 'pair', 'module' => 'alic_route_op',
                 'text' => 'To further optimize routes, add the Route Optimization monthly service.',
                 'works' => 'Works with your Route Optimization.'],
            ],
            'groups'  => [
                ['head' => 'Route Management', 'items' => [
                    'View multiple routes on a map to place new customers',
                    'Draw map boundaries around customers to create or edit routes and run reports',
                    'Create or adjust routes based on the driver’s stop order',
                ]],
                ['head' => 'Mobile & Driver Tools', 'items' => [
                    'View routes on a mobile device',
                    'Turn by turn navigation to the next stop on route (Android)',
                    'Record extra charges, missed stops, blocked dumpsters',
                    'Take photos while on route and save them to customer accounts',
                    'Drivers can request edits to the order of route stops',
                    'Drivers can exchange messages with the office, and with other drivers',
                    'Use voice commands to work hands-free',
                    'Track driver progress in real-time',
                    'Will continue to operate in areas with poor connection, recording progress and updating when connection is reestablished',
                ]],
                ['head' => 'Reporting', 'items' => [
                    'View information in list, report and map formats',
                    'Draw map boundaries around customers to run reports',
                    'Track route activity: extras, missed stops, driver route times',
                    'Monitor service/billing address errors',
                    'Track fuel costs and locations, truck breakdowns and more',
                ]],
            ],
            'icon'    => 'icon-teleroute.svg',
            'enabled' => true,
        ],
        'route_optimization' => [
            'title'   => 'Route Optimization',
            'what'    => '',
            'intro'   => 'Route Optimization is a monthly service that works with the Routing module and Address Verification Service (AVS) to assist with creating routes that maximize efficiency.',
            'notes'   => [
                ['type' => 'requires', 'module' => 'alic_routing,alic_avs', 'text' => 'Routing and AVS required.', 'works' => ''],
                ['type' => 'pair', 'module' => 'alic_tr',
                 'text' => 'Integrates seamlessly with TeleRoute.',
                 'works' => 'Integrates seamlessly with your TeleRoute.'],
            ],
            'groups'  => [
                ['head' => 'Route Planning', 'items' => [
                    'Prioritize right-hand turns when routing customers for driver convenience',
                    'Automatically arrange routed customers by the next nearest stop',
                    'Add groups of new customers to existing routes',
                    'Split one route into multiple routes or combine multiple routes into one',
                    'Optimize routes of up to 2,000 customers at once',
                    'Continue working in Trash Flow while routes optimize in the background',
                    'Newly optimized routes should be reviewed with drivers for accuracy',
                ]],
                ['head' => 'Benefits', 'items' => [
                    'Easy to use, one-click optimization',
                    'Significantly reduces route planning time',
                    'Lower mileage and fuel costs with more efficient routes',
                    'Minimize driver training time with simplified route sequencing',
                ]],
            ],
            'icon'    => 'icon-route-optimization.svg',
            'enabled' => true,
        ],
        'support' => [
            'title'   => 'Tech Support / Service Contract',
            'what'    => 'On Call. All The Time.',
            'intro'   => 'Real human beings, 24 hours a day, 7 days a week. Industry leading technical support.',
            'notes'   => [],
            'groups'  => [
                ['head' => 'What’s Included', 'items' => [
                    'Tech support: a real person by phone or email, 24 hours a day, 365 days a year',
                    'Training: for new features as you upgrade, a refresher, or new employees',
                    'Software updates: keep Trash Flow up to date and get the latest features as they’re released',
                ]],
            ],
            'icon'    => 'icon-support.svg',
            'enabled' => true,
        ],
    ];
}

/** Section keys in the order an admin sees them on the settings screen. */
function tfqb_package_section_keys(): array {
    return array_keys(tfqb_package_default_sections());
}

/** Saved admin edits merged over the defaults (whole fields replace defaults). */
function tfqb_package_sections(): array {
    $defaults = tfqb_package_default_sections();
    $saved = function_exists('get_option') ? get_option('tfqb_package_text', []) : [];
    if (!is_array($saved)) {
        $saved = [];
    }
    foreach ($defaults as $key => $def) {
        if (!isset($saved[$key]) || !is_array($saved[$key])) {
            continue;
        }
        foreach (['title', 'what', 'intro', 'notes', 'groups', 'icon', 'enabled'] as $f) {
            if (array_key_exists($f, $saved[$key])) {
                $defaults[$key][$f] = $saved[$key][$f];
            }
        }
    }
    return $defaults;
}
