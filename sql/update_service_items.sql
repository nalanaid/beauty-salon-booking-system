-- =============================================
-- Hair Styling: Cuts & Styling
-- =============================================
UPDATE service_items SET
    description = 'Precision cut tailored to your face shape, hair texture, and lifestyle. Includes wash, blow-dry, and finish.',
    price = 650.00, duration_minutes = 60
WHERE name = 'Women''s Cut' AND sub_service_id = (SELECT id FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1);

UPDATE service_items SET
    description = 'Classic or modern men''s cut using scissor and clipper techniques. Includes styling and product finish.',
    price = 450.00, duration_minutes = 45
WHERE name = 'Men''s Cut' AND sub_service_id = (SELECT id FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1);

UPDATE service_items SET
    description = 'Professional blowout for smooth, voluminous hair. Ideal for special occasions or everyday polish.',
    price = 550.00, duration_minutes = 50
WHERE name = 'Blowout' AND sub_service_id = (SELECT id FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1);

UPDATE service_items SET
    description = 'A flat-iron smoothing technique that leaves hair silky, straight, and incredibly glossy for up to 2 weeks.',
    price = 800.00, duration_minutes = 90
WHERE name = 'Silk Press' AND sub_service_id = (SELECT id FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1);

-- =============================================
-- Hair Styling: Coloring
-- =============================================
UPDATE service_items SET
    description = 'All-over single color application for a rich, bold, and uniform look. Includes toning and a nourishing finish.',
    price = 1200.00, duration_minutes = 90
WHERE name = 'Full Color';

UPDATE service_items SET
    description = 'Freehand color painting technique that creates a natural, sun-kissed gradient. Low maintenance and high impact.',
    price = 2500.00, duration_minutes = 150
WHERE name = 'Balayage';

UPDATE service_items SET
    description = 'Foil-applied highlights and lowlights for dimensional depth and contrast that frames your face beautifully.',
    price = 1800.00, duration_minutes = 120
WHERE name = 'Highlights & Lowlights';

UPDATE service_items SET
    description = 'Expert color analysis and repair for uneven, overlapping, or previously damaged color. Results may vary.',
    price = 2800.00, duration_minutes = 180
WHERE name = 'Color Correction';

-- =============================================
-- Hair Styling: Treatments
-- =============================================
UPDATE service_items SET
    description = 'Brazilian keratin treatment that eliminates frizz and seals the cuticle for silky, manageable hair lasting 3–5 months.',
    price = 3500.00, duration_minutes = 180
WHERE name = 'Keratin Treatment';

UPDATE service_items SET
    description = 'Intensive moisture mask infused with amino acids and oils to deeply nourish and repair dry or damaged strands.',
    price = 700.00, duration_minutes = 45
WHERE name = 'Deep Conditioning';

UPDATE service_items SET
    description = 'Targeted scalp exfoliation and serum application to balance sebum production and promote a healthy scalp environment.',
    price = 850.00, duration_minutes = 60
WHERE name = 'Scalp Treatment';

UPDATE service_items SET
    description = 'Advanced bond-rebuilding system (Olaplex-style) that repairs structural damage from bleach, heat, and chemical processing.',
    price = 1500.00, duration_minutes = 75
WHERE name = 'Bond Repair Treatment';

-- =============================================
-- Hair Styling: Extensions
-- =============================================
UPDATE service_items SET
    description = 'Flat, adhesive tape extensions applied in rows for seamless volume and length. Lasts 6–8 weeks.',
    price = 4500.00, duration_minutes = 120
WHERE name = 'Tape-In Extensions';

UPDATE service_items SET
    description = 'Hair weft sewn into a cornrow braid base for lasting fullness and length. Best for thick hair types.',
    price = 3800.00, duration_minutes = 150
WHERE name = 'Sew-In Weave';

UPDATE service_items SET
    description = 'Temporary wefts clipped in for instant volume or length. Ideal for special events and everyday wear.',
    price = 2000.00, duration_minutes = 30
WHERE name = 'Clip-In Extensions';

UPDATE service_items SET
    description = 'Keratin-bonded strand-by-strand extensions for the most natural look and feel. Lasts up to 3 months.',
    price = 6500.00, duration_minutes = 240
WHERE name = 'Fusion Extensions';

-- =============================================
-- Hair Spa
-- =============================================
UPDATE service_items SET description = 'Restores lost moisture and elasticity to dry, brittle hair using a hydrating protein mask treatment.', price = 750.00, duration_minutes = 50 WHERE name = 'Moisture Repair';
UPDATE service_items SET description = 'Strengthens weak and brittle hair with a concentrated protein complex to prevent breakage and shedding.', price = 850.00, duration_minutes = 60 WHERE name = 'Protein Rebuild';
UPDATE service_items SET description = 'Gentle hydration treatment formulated to protect and extend the vibrancy of colored or chemically processed hair.', price = 900.00, duration_minutes = 60 WHERE name = 'Color-Safe Rescue';
UPDATE service_items SET description = 'Premium conditioning ritual using exotic botanical oils like marula and rosehip for ultimate softness and shine.', price = 1200.00, duration_minutes = 75 WHERE name = 'Luxury Hydration';

UPDATE service_items SET description = 'Smooths all hair types with a 3-month frizz-free Brazilian blowout treatment using professional-grade formula.', price = 3500.00, duration_minutes = 150 WHERE name = 'Brazilian Blowout';
UPDATE service_items SET description = 'Quick 90-minute keratin application that reduces frizz and adds shine. Perfect for clients on a schedule.', price = 1800.00, duration_minutes = 90 WHERE name = 'Express Keratin';
UPDATE service_items SET description = 'A glossing treatment focused on imparting an intense mirror-like shine and smoothness without too much straightening.', price = 1400.00, duration_minutes = 75 WHERE name = 'Sleek & Shine';
UPDATE service_items SET description = 'Formaldehyde-free smoothing treatment gentle enough for sensitive scalps and chemically treated hair.', price = 2200.00, duration_minutes = 120 WHERE name = 'Organic Smoothing';

UPDATE service_items SET description = 'Invigorating sugar and sea salt scrub that clears product buildup, dead skin, and excess oils from the scalp.', price = 650.00, duration_minutes = 45 WHERE name = 'Detox Scrub';
UPDATE service_items SET description = 'Tea tree and peppermint-infused treatment that soothes irritation, redness, and itchiness on a reactive scalp.', price = 700.00, duration_minutes = 45 WHERE name = 'Cooling Tea Tree';
UPDATE service_items SET description = 'Scalp massage ritual with a stimulating serum designed to enhance blood circulation and encourage healthy hair growth.', price = 850.00, duration_minutes = 60 WHERE name = 'Growth Stimulator';
UPDATE service_items SET description = 'Anti-dandruff treatment combining zinc and salicylic acid to eliminate flakes and balance the scalp environment.', price = 750.00, duration_minutes = 50 WHERE name = 'Dandruff Defense';

UPDATE service_items SET description = 'Traditional warm coconut oil wrap that deeply nourishes the scalp and hair shaft from root to tip.', price = 600.00, duration_minutes = 45 WHERE name = 'Classic Coconut Oil';
UPDATE service_items SET description = '"Liquid gold" argan oil infusion for unmatched softness, frizz control, and a gorgeous glossy sheen.', price = 900.00, duration_minutes = 60 WHERE name = 'Argan Oil Infusion';
UPDATE service_items SET description = 'A lightweight oil blend ideal for fine or oily hair types — hydrates without weighing hair down.', price = 700.00, duration_minutes = 45 WHERE name = 'Jojoba & Almond';
UPDATE service_items SET description = 'Warm lavender and chamomile oil therapy paired with a calming scalp massage for full body relaxation.', price = 800.00, duration_minutes = 60 WHERE name = 'Lavender Dream';

-- =============================================
-- Facials
-- =============================================
UPDATE service_items SET description = 'Uses targeted radio frequency energy to firm and tighten sagging skin without any invasive procedures.', price = 2500.00, duration_minutes = 60 WHERE name = 'Radio Frequency Lift';
UPDATE service_items SET description = 'Marine collagen mask that plumps fine lines and restores youthful firmness and skin elasticity.', price = 1500.00, duration_minutes = 60 WHERE name = 'Collagen Boost Mask';
UPDATE service_items SET description = 'Expert facial lifting massage using Japanese Kobido and gua sha techniques to sculpt and tone facial muscles.', price = 1200.00, duration_minutes = 75 WHERE name = 'Firming Massage';
UPDATE service_items SET description = 'FDA-cleared red LED light session that penetrates deep to reduce fine lines and promote collagen production.', price = 1000.00, duration_minutes = 30 WHERE name = 'LED Therapy';

UPDATE service_items SET description = 'Maximum-absorption hyaluronic acid facial for intensely parched skin. Leaves skin visibly plumped and dewy.', price = 1200.00, duration_minutes = 60 WHERE name = 'Hyaluronic Deep Quench';
UPDATE service_items SET description = 'Aloe vera and chamomile infusion treatment for sensitive, reactive, or sun-damaged skin types.', price = 950.00, duration_minutes = 45 WHERE name = 'Aloe Vera Soothing';
UPDATE service_items SET description = 'Mineral-rich seaweed mask that tightens pores, firms skin, and delivers a luminous, moist finish.', price = 1100.00, duration_minutes = 60 WHERE name = 'Seaweed Hydration Mask';
UPDATE service_items SET description = 'Pressurized oxygen infusion to push active serums deep into the skin for instant radiance and hydration.', price = 1500.00, duration_minutes = 60 WHERE name = 'Oxygen Infusion';

UPDATE service_items SET description = 'BHA chemical exfoliant peel that unclogs pores, removes dead skin cells, and reduces active breakouts effectively.', price = 1200.00, duration_minutes = 60 WHERE name = 'Salicylic Acid Peel';
UPDATE service_items SET description = 'Deep-cleansing kaolin and bentonite clay mask to draw out impurities and visibly minimize enlarged pores.', price = 900.00, duration_minutes = 45 WHERE name = 'Detoxifying Clay Mask';
UPDATE service_items SET description = 'Electrical high-frequency wand that eliminates acne-causing bacteria on contact and reduces redness and swelling.', price = 1100.00, duration_minutes = 45 WHERE name = 'High Frequency Zap';
UPDATE service_items SET description = 'Manual comedone extraction performed by a licensed esthetician to safely clear blackheads and whiteheads.', price = 800.00, duration_minutes = 60 WHERE name = 'Pore Extraction';

UPDATE service_items SET description = 'High-potency vitamin C serum facial that neutralizes free radicals and delivers an instant luminous, even-toned glow.', price = 1200.00, duration_minutes = 60 WHERE name = 'Vitamin C Boost';
UPDATE service_items SET description = 'Gentle lactic acid resurfacing peel ideal for dullness, sun spots, and mild hyperpigmentation.', price = 1000.00, duration_minutes = 45 WHERE name = 'Lactic Acid Glow';
UPDATE service_items SET description = 'Traditional luxury facial using powdered pearl enzymes to naturally brighten and refine skin texture.', price = 1400.00, duration_minutes = 60 WHERE name = 'Pearl Powder Mask';
UPDATE service_items SET description = 'Fine crystal or diamond-tip abrasion treatment to remove the top layer of dull skin and reveal a glowing complexion.', price = 1300.00, duration_minutes = 60 WHERE name = 'Microdermabrasion';

-- =============================================
-- Grooming
-- =============================================
UPDATE service_items SET description = 'Clean up and precise edge lining to define your beard shape and remove stray hairs. Great for maintenance.', price = 350.00, duration_minutes = 30 WHERE name = 'Basic Shape Up';
UPDATE service_items SET description = 'Full beard fade blended seamlessly into the hairline using precision clippers and scissors for a polished look.', price = 550.00, duration_minutes = 45 WHERE name = 'Detailed Fade & Trim';
UPDATE service_items SET description = 'Warm towel applied before trimming to soften coarse beard hair, open pores, and allow a closer, smoother result.', price = 650.00, duration_minutes = 50 WHERE name = 'Hot Towel Beard Treatment';
UPDATE service_items SET description = 'Detailed attention to the mustache: trimming, shaping, and curling to complement your overall facial aesthetic.', price = 400.00, duration_minutes = 30 WHERE name = 'Mustache Sculpting';

UPDATE service_items SET description = 'Professional scissor-and-clipper men''s cut that is clean, sharp, and tailored for a polished executive look.', price = 500.00, duration_minutes = 45 WHERE name = 'Executive Cut';
UPDATE service_items SET description = 'Contemporary fade with custom carved line art or design. Great for those who want something bold and expressive.', price = 650.00, duration_minutes = 60 WHERE name = 'Fade & Design';
UPDATE service_items SET description = 'Short uniform clipper cut for a clean, minimal, low-maintenance style. Includes shape-up and edge detail.', price = 350.00, duration_minutes = 30 WHERE name = 'Buzz Cut';
UPDATE service_items SET description = 'All-scissor haircut that creates natural movement and texture. Ideal for medium to longer hair lengths.', price = 580.00, duration_minutes = 60 WHERE name = 'Scissor Cut';

UPDATE service_items SET description = 'Traditional straight razor shave using hot towel prep, shaving cream, and aftershave balm for the smoothest finish.', price = 600.00, duration_minutes = 45 WHERE name = 'Straight Razor Shave';
UPDATE service_items SET description = 'Pre-shave exfoliation scrub paired with a razor shave to prevent ingrown hairs, bumps, and razor irritation.', price = 700.00, duration_minutes = 50 WHERE name = 'Exfoliating Shave';
UPDATE service_items SET description = 'Extra-gentle shave using sensitive-skin gels and calming aftercare to minimize razor burn and redness.', price = 650.00, duration_minutes = 45 WHERE name = 'Sensitive Skin Shave';
UPDATE service_items SET description = 'Full scalp straight razor shave with hot towel prep, soothing balm, and an edge-perfect clean finish.', price = 750.00, duration_minutes = 60 WHERE name = 'Head Shave';

UPDATE service_items SET description = 'Quick and precise threading to remove stray brow hairs and define a clean natural arch shape.', price = 300.00, duration_minutes = 20 WHERE name = 'Shape & Clean up';
UPDATE service_items SET description = 'Threading paired with a semi-permanent brow tint to naturally enhance color, definition, and fullness.', price = 500.00, duration_minutes = 35 WHERE name = 'Threading & Tinting';
UPDATE service_items SET description = 'Restructuring treatment that redefines a bold, sharp, and lifted brow arch for a more sculpted appearance.', price = 450.00, duration_minutes = 30 WHERE name = 'Arch Restructuring';
UPDATE service_items SET description = 'Quick threading focused on the glabella (between-brow) area to clear a unibrow or stray center hairs.', price = 200.00, duration_minutes = 15 WHERE name = 'Unibrow Clearing';

-- =============================================
-- Makeup
-- =============================================
UPDATE service_items SET description = 'Feather-light, skin-toned base with subtle mascara and lip balm for a fresh, effortlessly natural finish.', price = 800.00, duration_minutes = 45 WHERE name = 'Natural No-Makeup Look';
UPDATE service_items SET description = 'Glowing skin, defined brows, soft eye shadow, and a flattering lip. Perfect for daytime events or everyday wear.', price = 1000.00, duration_minutes = 60 WHERE name = 'Soft Glam';
UPDATE service_items SET description = 'Long-wear, non-transferable professional makeup optimized to stay flawless through a full workday.', price = 1100.00, duration_minutes = 60 WHERE name = 'Work & Professional';
UPDATE service_items SET description = 'A 20-minute express service for a flawless base, a pop of lip, and set finish. Ideal between appointments.', price = 500.00, duration_minutes = 20 WHERE name = 'Quick Touch-up';

UPDATE service_items SET description = 'Bold, blended smokey eye with full coverage base and a nude or bold red lip for an unforgettable evening look.', price = 1500.00, duration_minutes = 75 WHERE name = 'Smokey Eye Special';
UPDATE service_items SET description = 'Full contour, highlight, and dramatic eye with a bold lip for a complete high-impact event-ready transformation.', price = 1800.00, duration_minutes = 90 WHERE name = 'Full Glam Outing';
UPDATE service_items SET description = 'Age-appropriate, long-wear makeup with elegant eye details and a sophisticated color palette for formal events.', price = 1400.00, duration_minutes = 75 WHERE name = 'Prom/Formal Makeup';
UPDATE service_items SET description = 'Flawless matte or dewy finish using HD and airbrush-compatible products built for cameras and flash photography.', price = 2500.00, duration_minutes = 90 WHERE name = 'Red Carpet Ready';

UPDATE service_items SET description = 'Coordinated, complementary makeup for the entire bridal party to ensure a unified and cohesive aesthetic on the day.', price = 1200.00, duration_minutes = 60 WHERE name = 'Classic Bridesmaid';
UPDATE service_items SET description = 'One-on-one consult to assess skin tone, test products, and plan your wedding look well in advance of your big day.', price = 800.00, duration_minutes = 60 WHERE name = 'Bridal Consultation';
UPDATE service_items SET description = 'Refined, anti-aging look for the mother of the bride using long-wear, skin-kind products for an elegant result.', price = 1300.00, duration_minutes = 75 WHERE name = 'Mother of the Bride';
UPDATE service_items SET description = 'Full run-through of your complete bridal look using wedding-day products. Includes lash application and photos.', price = 2200.00, duration_minutes = 120 WHERE name = 'Full Bridal Trial';

UPDATE service_items SET description = 'Bold, boundary-pushing editorial makeup for runway, editorial shoots, and avant-garde themed events.', price = 2500.00, duration_minutes = 90 WHERE name = 'High Fashion Look';
UPDATE service_items SET description = 'Full character makeup including base transformation, prosthetics-ready prep, and detailed special effects contouring.', price = 2000.00, duration_minutes = 90 WHERE name = 'Costume / Theatrical';
UPDATE service_items SET description = 'Precise multi-color graphic liner designs for the eye area. Great for music events, photoshoots, or fashion shows.', price = 1200.00, duration_minutes = 60 WHERE name = 'Graphic Liners';
UPDATE service_items SET description = 'Studio-ready, camera-optimized makeup using high-pigment and airbrush products for crisp, professional results.', price = 2000.00, duration_minutes = 90 WHERE name = 'Photoshoot Ready';

-- =============================================
-- Nails
-- =============================================
UPDATE service_items SET description = 'Quick file, buff, shape, cuticle push, and single coat of your classic polish. In and out in no time.', price = 350.00, duration_minutes = 30 WHERE name = 'Express Mani';
UPDATE service_items SET description = 'Full cuticle care, hand massage, nail shaping, and choice of regular polish in your preferred finish.', price = 550.00, duration_minutes = 50 WHERE name = 'Signature Manicure';
UPDATE service_items SET description = 'Warm paraffin wax hand dip added to the signature manicure for deep moisture and therapy for dry/cracked hands.', price = 700.00, duration_minutes = 65 WHERE name = 'Paraffin Mani';
UPDATE service_items SET description = 'Heated basalt stones used during the hand massage for deeper tension relief and a luxurious sensory experience.', price = 750.00, duration_minutes = 70 WHERE name = 'Hot Stone Mani';

UPDATE service_items SET description = 'Foot soak, nail trim and file, cuticle care, exfoliating scrub, and a fresh coat of polish. Clean and fresh.', price = 400.00, duration_minutes = 40 WHERE name = 'Express Pedi';
UPDATE service_items SET description = 'Indulgent 60-minute pedicure with an extended relaxing foot massage and full exfoliation treatment.', price = 750.00, duration_minutes = 60 WHERE name = 'Spa Pedicure';
UPDATE service_items SET description = 'Targeted heel and sole treatment using a foot file and intensive moisturizing mask to soften rough skin.', price = 650.00, duration_minutes = 55 WHERE name = 'Callus Treatment';
UPDATE service_items SET description = 'Unique jelly-formula foot soak that transforms into a gelatinous texture for next-level hydration and relaxation.', price = 800.00, duration_minutes = 60 WHERE name = 'Jelly Pedicure';

UPDATE service_items SET description = 'Long-lasting UV gel polish that cures in seconds and remains chip-free for up to 3 weeks. Removal included.', price = 750.00, duration_minutes = 60 WHERE name = 'Gel Manicure';
UPDATE service_items SET description = 'Chip-resistant gel polish applied to toenails. Lasts 3–4 weeks with a glossy, salon-perfect finish.', price = 800.00, duration_minutes = 60 WHERE name = 'Gel Pedicure';
UPDATE service_items SET description = 'Shellac — the original two-week nail color system. Combines gel strength with nail-friendly polish flexibility.', price = 700.00, duration_minutes = 55 WHERE name = 'Shellac Polish';
UPDATE service_items SET description = 'Careful soak-off removal of gel or shellac followed by nourishing cuticle oil and a strengthening base coat.', price = 350.00, duration_minutes = 30 WHERE name = 'Safe Removal & Care';

UPDATE service_items SET description = 'Liquid and powder acrylic nail extensions sculpted to your desired length and shape. Includes base coat and color.', price = 1200.00, duration_minutes = 90 WHERE name = 'Acrylic Extensions';
UPDATE service_items SET description = 'Odor-free, chip-resistant powder system applied in layers for flexible, ultra-durable color that lasts 3–4 weeks.', price = 1100.00, duration_minutes = 80 WHERE name = 'Dip Powder Set';
UPDATE service_items SET description = 'Sculpted hard gel extensions offering strength and flexibility. Natural-looking and gentle on the natural nail.', price = 1400.00, duration_minutes = 100 WHERE name = 'Hard Gel Builder';
UPDATE service_items SET description = 'Freehand hand-painted nail art with intricate designs, gems, and embellishments. Pricing varies by complexity.', price = 1500.00, duration_minutes = 120 WHERE name = 'Custom Nail Art';

-- =============================================
-- Massages
-- =============================================
UPDATE service_items SET description = 'A classic full-body Swedish massage using long gliding strokes to ease muscle tension and calm the nervous system.', price = 900.00, duration_minutes = 60 WHERE name = '60 Min Swedish';
UPDATE service_items SET description = 'Extended Swedish session ideal for a deeper level of relaxation, covering all major muscle groups thoroughly.', price = 1200.00, duration_minutes = 90 WHERE name = '90 Min Swedish';
UPDATE service_items SET description = 'Side-by-side Swedish massage for couples in a private suite. A shared luxury ritual for two.', price = 2200.00, duration_minutes = 60 WHERE name = 'Couples Swedish';
UPDATE service_items SET description = 'A 30-minute express session targeting neck, shoulders, and back for fast relief during a busy day.', price = 550.00, duration_minutes = 30 WHERE name = 'Express Swedish';

UPDATE service_items SET description = 'Firm pressure applied to a specific knot, trigger point, or tension area only. Ideal for chronic spot pain relief.', price = 750.00, duration_minutes = 45 WHERE name = 'Targeted Relief';
UPDATE service_items SET description = 'Slow, firm, sustained pressure targeting the deeper fascia and muscle layers to relieve chronic pain and tightness.', price = 1100.00, duration_minutes = 60 WHERE name = '60 Min Deep Tissue';
UPDATE service_items SET description = 'Combines deep tissue pressure with dynamic stretching techniques designed for athletes and active individuals.', price = 1400.00, duration_minutes = 90 WHERE name = 'Sports Massage';
UPDATE service_items SET description = 'A full-body 90-minute intensive deep tissue session targeting every major muscle group from head to toe.', price = 1600.00, duration_minutes = 90 WHERE name = 'Full Body Intensive';

UPDATE service_items SET description = 'Heated smooth basalt stones placed on key energy points and used during massage to deeply melt tension and stress.', price = 1200.00, duration_minutes = 60 WHERE name = 'Warm Basalt Stones';
UPDATE service_items SET description = 'Full-body combination massage using warm stones alongside traditional hand techniques for a truly immersive experience.', price = 1500.00, duration_minutes = 60 WHERE name = '60 Min Hot Stone';
UPDATE service_items SET description = 'Extended 90-minute hot stone ritual with a premium nourishing oil of your choice and a guided breathing sequence.', price = 1900.00, duration_minutes = 90 WHERE name = '90 Min Ultimate Stone';
UPDATE service_items SET description = 'Hot stone massage focused exclusively on the back, neck, and shoulders — where tension accumulates the most.', price = 900.00, duration_minutes = 45 WHERE name = 'Back & Shoulder Stone';

UPDATE service_items SET description = 'Full-body massage using lavender and bergamot essential oils to ease anxiety, quiet the mind, and improve sleep.', price = 1000.00, duration_minutes = 60 WHERE name = 'Lavender Relaxation';
UPDATE service_items SET description = 'Eucalyptus and peppermint oils used in a stimulating full-body massage to open airways and clear mental fog.', price = 1000.00, duration_minutes = 60 WHERE name = 'Eucalyptus Relief';
UPDATE service_items SET description = 'A revitalizing massage using citrus and lemongrass oils to boost energy, lift mood, and restore vitality.', price = 1000.00, duration_minutes = 60 WHERE name = 'Citrus Energizing';
UPDATE service_items SET description = 'Choose your favorite essential oils and our therapist will blend a personalized aroma massage just for you.', price = 1200.00, duration_minutes = 75 WHERE name = 'Custom Essential Blend';
