<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        foreach (['card_heading','card_tag','card_description','card_subtitle','card_button_label','card_feature'] as $column) {
            if (!Schema::hasColumn('properties', $column)) Schema::table('properties', fn (Blueprint $table) => $table->text($column)->nullable());
        }
        foreach (['home_excerpt','home_meta','home_order'] as $column) {
            if (!Schema::hasColumn('testimonials', $column)) Schema::table('testimonials', fn (Blueprint $table) => $table->text($column)->nullable());
        }
        $data = json_decode(<<<'CONTENT'
{
  "starters": [
    {
      "question": "What time is check-in/check-out?",
      "answer": "Check-in is at 3:00 PM and check-out is at 11:00 AM. Early check-in and late check-out may be available upon request, subject to availability. Please contact us at least 24 hours in advance.",
      "type": "booking"
    },
    {
      "question": "Can I cancel or modify my reservation?",
      "answer": "Yes. We offer free cancellation up to 7 days before check-in. Cancellations within 7 days are subject to the active cancellation policy. Modifications are subject to availability.",
      "type": "booking"
    },
    {
      "question": "Is there a minimum stay requirement?",
      "answer": "Most weekends require a minimum 2-night stay. During peak season, some dates may require a 3-5 night minimum. Contact us for specific requirements for your dates.",
      "type": "booking"
    },
    {
      "question": "Do you require a security deposit?",
      "answer": "A refundable security deposit may be required depending on the property and length of stay. Any deposit or hold is shown before booking.",
      "type": "booking"
    },
    {
      "question": "What payment methods do you accept?",
      "answer": "We accept major credit cards through the secure direct booking checkout. Payment options are shown clearly before confirmation.",
      "type": "payment"
    },
    {
      "question": "When is payment due?",
      "answer": "Payment timing depends on the selected dates, property, and booking rules. Any deposit, balance, or scheduled payment details are shown during checkout.",
      "type": "payment"
    },
    {
      "question": "Are there any additional fees?",
      "answer": "Cleaning fees, taxes, pet fees, or any property-specific charges are displayed in the quote before you confirm your booking.",
      "type": "payment"
    },
    {
      "question": "How far is the property from the airport?",
      "answer": "Drive times vary by arrival airport and road conditions. We can help with directions and local planning before arrival.",
      "type": "location"
    },
    {
      "question": "Is there parking available?",
      "answer": "Yes. Properties include convenient parking details in the arrival information sent before your stay.",
      "type": "location"
    },
    {
      "question": "What is the nearest town or grocery store?",
      "answer": "The nearest town and grocery options are a short drive away. We share local recommendations with guests before arrival.",
      "type": "location"
    },
    {
      "question": "Is WiFi included?",
      "answer": "Yes. The homes include WiFi suitable for remote work, streaming, and everyday travel needs.",
      "type": "amenities"
    },
    {
      "question": "Do the condos have air conditioning?",
      "answer": "Yes. The condos include air conditioning for comfortable Your Location stays.",
      "type": "amenities"
    },
    {
      "question": "Are kitchens fully equipped?",
      "answer": "Yes. Kitchens are stocked for real meals, including cookware, dishes, appliances, and everyday essentials.",
      "type": "amenities"
    },
    {
      "question": "Is there a pool? Are there pool hours?",
      "answer": "Pool access depends on the property. Where available, pool details and hours are included in the property information and pre-arrival notes.",
      "type": "amenities"
    },
    {
      "question": "What activities are available nearby?",
      "answer": "Guests can explore waterfalls, beaches, surf lessons, canopy tours, wildlife, dining, and day trips nearby.",
      "type": "activities"
    },
    {
      "question": "Do you provide airport transportation?",
      "answer": "Transportation can often be arranged or recommended. Contact us with your arrival plans and we will help coordinate options.",
      "type": "activities"
    },
    {
      "question": "Is it safe to drink the water?",
      "answer": "Most guest areas have safe water access, and property-specific guidance is included in the arrival information.",
      "type": "activities"
    }
  ],
  "faqs": [
    {
      "question": "How do I book?",
      "answer": "Use the availability search on this site to choose dates, guests and a home. You will continue to our Hostaway reservation pages for live rates and payment. You can also email info@lavidabelize.com or call +1 877-823-5493.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "What payments do you accept?",
      "answer": "On the website we accept major credit cards. We also accept PayPal, Cash App, Zelle and Venmo for US guests, and bank transfers for Belize guests. Contact us with questions.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "Where is La Vida Belize?",
      "answer": "204 Plantation, Placencia Road, Placencia, Stann Creek, Belize — on the Placencia Peninsula, with Maya Beach and Placencia Village a short drive away.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "Which homes can I book?",
      "answer": "The Casa (up to 6 guests), the Casita (up to 3) and the Studio (up to 2). Together they sleep 11. Ask us if you would like more than one home.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "Are pets allowed?",
      "answer": "We love pets, but we cannot accommodate them at the property. Service animals are permitted — please tell us in advance.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "What amenities are included?",
      "answer": "Wi-Fi, air conditioning, fully equipped kitchens, private bathrooms, and access to the beach, pier and pools. Kayaks, bicycles and snorkeling gear are available. Details vary by home.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "Is there a minimum stay?",
      "answer": "Minimum stay can vary by season and accommodation. Live dates on the booking pages show what is available for your trip.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "What is the cancellation policy?",
      "answer": "The policy can vary by time of year and length of stay. Please review the terms on the reservation page for your dates, or contact us.",
      "type": "general",
      "property_id": null
    },
    {
      "question": "What is nearby?",
      "answer": "Snorkeling, diving, fishing, village restaurants, Maya sites, wildlife tours and jungle adventures. Many operators pick up at La Vida. See our Explore page for dining and outing ideas.",
      "type": "general",
      "property_id": null
    }
  ],
  "reviews": [
    {
      "name": "Jason G.",
      "message": "“La Vida Belize is truly a home away from home. The house is beautiful and well-maintained. The kitchen has everything you could ever need. The views are amazing and we caught fish just off the beach via the kayak.”",
      "profile": "November 2025",
      "score": "5",
      "status": "true",
      "is_home": "true",
      "property_id": null,
      "home_excerpt": "La Vida Belize is truly a home away from home. The house is beautiful and well-maintained. The views are amazing and we caught fish just off the beach via the kayak.",
      "home_meta": "La Vida Belize · November 2025",
      "home_order": 2
    },
    {
      "name": "Michael B.",
      "message": "“After four days hiking in the mountains and jungle, we were ready to slow down. From the moment we saw the casita, we knew we chose the right spot. Perfectly tended and welcoming… from the tumbled stone path and the blooming hibiscus to the reviving plunge pool and coconut palms. The private pier, complete with palapa, was our go-to spot for spectacular sunrises and stargazing.”",
      "profile": "November 2025",
      "score": "5",
      "status": "true",
      "is_home": "true",
      "property_id": null,
      "home_excerpt": "From the moment we saw the casita, we knew we chose the right spot. Perfectly tended and welcoming… we felt as if it was our own oasis.",
      "home_meta": "La Vida Casita · November 2025",
      "home_order": 1
    },
    {
      "name": "Alyssa T.",
      "message": "“THE BEST Airbnb we ever stayed at. Came here for our honeymoon and it was everything we could’ve imagined… close enough to the restaurants and the village, but far enough away for total privacy. Pablo the groundskeeper was absolutely amazing. We picked and cracked coconuts every morning for our smoothies.”",
      "profile": "October 2025",
      "score": "5",
      "status": "true",
      "is_home": "true",
      "property_id": null,
      "home_excerpt": "Came here for our honeymoon and it was everything we could’ve imagined. Close enough to the village, far enough away for complete privacy.",
      "home_meta": "La Vida Belize · October 2025",
      "home_order": 3
    },
    {
      "name": "Karen N.",
      "message": "“Wonderful! We loved our stay at La Vida. We wanted a week away from our cold winter and this was perfect!”",
      "profile": "March 2024",
      "score": "5",
      "status": "true",
      "is_home": "true",
      "property_id": null,
      "home_excerpt": "Wonderful! We loved our stay at La Vida. We wanted a week away from our cold winter and this was perfect!",
      "home_meta": "La Vida Belize · March 2024",
      "home_order": 4
    },
    {
      "name": "Jason C.",
      "message": "“Fabulous place. Amazing place.”",
      "profile": "February 2024",
      "score": "5",
      "status": "true",
      "is_home": "false",
      "property_id": null
    },
    {
      "name": "Nicole Antonopoulos",
      "message": "“Great experience. We loved the bungalow! It was perfect for our needs.”",
      "profile": "January 2024",
      "score": "5",
      "status": "true",
      "is_home": "false",
      "property_id": null
    }
  ],
  "promos": [
    {
      "slug": "la-vida-belize-casa",
      "card_tag": "For family escapes",
      "card_subtitle": "Generous space. Effortless island living.",
      "card_description": "Bring everyone together in our spacious beachfront home, with its own pool and room to gather.",
      "card_feature": "Pool"
    },
    {
      "slug": "la-vida-belize-casita",
      "card_tag": "For slow mornings",
      "card_subtitle": "An intimate tropical hideaway.",
      "card_description": "A charming beachside retreat with its own plunge pool and deck, just steps from the palms and sea.",
      "card_feature": "Plunge pool"
    },
    {
      "slug": "la-vida-belize-studio",
      "card_tag": "For two of you",
      "card_subtitle": "Easygoing comfort by the coast.",
      "card_description": "Thoughtful and beautifully simple. A cozy home base for discovering Belize, with its own outdoor patio.",
      "card_feature": "Patio"
    }
  ]
}
CONTENT, true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['starters'] as $starter) {
            DB::table('faqs')->where('question', $starter['question'])->where('answer', $starter['answer'])
                ->where('type', $starter['type'])->where('property_id', 0)
                ->whereNull('question_ger')->whereNull('answer_ger')->delete();
        }
        foreach ($data['faqs'] as $row) {
            if (!DB::table('faqs')->where('question', $row['question'])->exists()) DB::table('faqs')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($data['reviews'] as $row) {
            if (!DB::table('testimonials')->where('name', $row['name'])->where('message', $row['message'])->exists()) DB::table('testimonials')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
        }
        // This shipped setting was an empty placeholder before the current footer was wired.
        DB::table('basic_settings')->where('name', 'footer_brand_sub')->where('value', '')->update(['value' => 'Three unique accommodations, a peaceful beachfront setting and a little place to call your own near Placencia, Belize.']);
        foreach ($data['promos'] as $row) {
            $slug = $row['slug']; unset($row['slug']);
            foreach ($row as $key => $value) DB::table('properties')->where('seo_url', $slug)->whereNull($key)->update([$key => $value]);
        }
    }
    public function down(): void
    {
        // Owner-edited content is deliberately retained on rollback.
    }
};
