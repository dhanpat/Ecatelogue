<?php
// ─── Ecatalogue — Root router ───────────────────────────────────
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/icons.php';

// If it's a vendor subdomain, render the storefront.
$vendor = detect_vendor();
if ($vendor) {
    $GLOBALS['vendor'] = $vendor;
    require __DIR__ . '/store/index.php';
    return;
}

// Subdomain request but no matching vendor → "Store not found" 404,
// not the apex marketing landing. (Behind Cloudflare's host rewrite,
// requests to <slug>.ecatelogue.in arrive here with the apex Host header
// because .htaccess can no longer route on the subdomain.)
if (!is_main_domain()) {
    require __DIR__ . '/store/index.php';
    return;
}

// Otherwise → the ecatalogue homepage
require __DIR__ . '/includes/site.php';
$guides = require __DIR__ . '/includes/guides.php';
$sample = sample_store_url();
$pic    = fn(string $n) => asset("/assets/img/home/$n.jpg");
$faq = [
    ['Is it free?', 'Yes, it is free to start. There is no commission on your orders, because the money never passes through us.'],
    ['How do I get paid?', 'Add your UPI ID once. Each order page then shows a UPI code with the exact amount, and the money goes straight from the customer\'s bank to yours. You can also offer cash on delivery.'],
    ['Do my customers have to install an app or make an account?', 'No. The link opens in any phone browser. They pick, fill in their address and place the order.'],
    ['What if the customer never presses Send on WhatsApp?', 'You still have the order. It is saved in your order book with the name, phone, address and items, so you can message them first.'],
    ['Can I do everything from my phone?', 'Yes. Adding products, changing prices, marking something sold out and handling orders all work on a phone. There is nothing to install.'],
    ['My products have different prices for each size. Is that possible?', 'Yes. Give each size, or each size and colour together, its own price and MRP, and mark any one of them sold out.'],
    ['Will I be found on Google?', 'Each product has its own page that Google can read. That does not promise a place in the results. Most early orders come from your own WhatsApp and Instagram.'],
    ['Can I use my own domain name?', 'Not yet. Your shop gets its own link, yourshop.' . preg_replace('~:\d+$~', '', cfg('apex_domain')) . '.'],
];
site_head('ecatalogue: an online shop for people who sell on WhatsApp', 'Put your products, sizes and prices on one link. Customers fill a bag and the order reaches you on WhatsApp with the address and total. Free to start, no commission.', '/');
?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<main>
<section class="hero"><div class="wrap">
  <div>
    <h1>Stop sending photos one by one. Send your shop.</h1>
    <p class="sub">Put your products, sizes and prices on one link. Customers fill their own bag, and the order reaches you on WhatsApp with the address and the total.</p>
    <?php name_form('shop1'); ?>
    <p class="free">Free to start. No commission on orders.</p>
  </div>
  <div class="stage">
    <div class="phone"><img src="<?= $pic('shop') ?>" width="780" height="1688" alt="A shop called Neelbagh open on a phone, with a bedsheet set and the shop's delivery details" fetchpriority="high"></div>
    <div class="slips"><div class="memo">
      <header><b>Order #1008</b><span>Neelbagh</span></header>
      <dl>
        <dt>Madder Jaal Bedsheet Set<small>King</small></dt><dd>₹2,050</dd>
        <dt>Madder Buta Cushion Cover<small>16 x 16 in, set of 2</small></dt><dd>₹649</dd>
        <dt>Coupon NEEL10</dt><dd>-₹250</dd>
        <dt class="hs">Delivery</dt><dd class="hs">Free</dd>
        <dt class="t">Total</dt><dd class="t">₹2,449</dd>
      </dl>
      <p class="to">Sourav Dutta, 41/B Lake Road, Kolkata 700029</p>
    </div></div>
  </div>
</div></section>

<section class="sec"><div class="wrap ask">
  <div><h2>You answer the same questions all day</h2>
    <p class="lead" style="margin-top:16px">Your customers are not difficult. The answers are just not in front of them. Your shop page answers before they ask, at 11 at night too.</p></div>
  <ul class="qa">
    <li><q>Price?</q><span>Written under every photo, for every size.</span></li>
    <li><q>L size hai kya?</q><span>Sizes that are sold out are crossed out.</span></li>
    <li><q>Aur photos bhejo na</q><span>Up to 10 photos on each product, with zoom.</span></li>
    <li><q>COD milega? Delivery kitna?</q><span>Your rules are on the page and added in the bag.</span></li>
    <li><q>Mera parcel kahan hai?</q><span>The order page shows packed, shipped and the tracking number.</span></li>
  </ul>
</div></section>

<section class="flow sec" id="how"><div class="wrap">
  <h2>Follow one order</h2>
  <p class="lead">These are real screens from our sample store. Yours will have your name, colour and products.</p>
  <ol class="steps">
    <li><figure><img src="<?= $pic('step1') ?>" width="780" height="1180" loading="lazy" alt="Product page with photos and price for the king size"></figure><h3>They choose</h3><p>Photos, size, price and saving. Each product has its own link for your status.</p></li>
    <li><figure><img src="<?= $pic('step2') ?>" width="780" height="1180" loading="lazy" alt="Bag with two items and a coupon that takes off 250 rupees"></figure><h3>They fill the bag</h3><p>Coupon, discount and delivery are worked out for them. No calculator, no mistakes.</p></li>
    <li><figure><img src="<?= $pic('step3') ?>" width="780" height="1180" loading="lazy" alt="Order page with a WhatsApp button and a UPI code for the exact amount"></figure><h3>They send and pay</h3><p>One tap sends the order to your WhatsApp. The UPI code already has the amount.</p></li>
    <li><figure><img src="<?= $pic('step4') ?>" width="780" height="1180" loading="lazy" alt="The seller's order screen with items, total and payment status"></figure><h3>You pack</h3><p>Confirm, print the slip, add the tracking number. The message to the customer is already written.</p></li>
  </ol>
  <?php if ($sample): ?><p class="cta"><a href="<?= h($sample) ?>">Open the sample store and place an order yourself</a>. Nothing is charged.</p><?php endif; ?>
</div></section>

<section class="sec"><div class="wrap">
  <h2>What you get</h2>
  <div class="kit">
    <section><h3>The shop</h3><ul><li>Your own link, name, logo and colour</li><li>Categories, search and sorting by price</li><li>Up to 10 photos on a product, shrunk on your phone before they upload</li><li>A separate price for each size and colour</li><li>Sold out with one tap, and back again</li></ul></section>
    <section><h3>The orders</h3><ul><li>An order book you can search by name, phone or city</li><li>New, confirmed, packed, shipped, delivered</li><li>Ready WhatsApp messages for each step and for payment reminders</li><li>Packing slip with the address in large letters</li><li>Repeat customers marked, so you can thank them</li></ul></section>
    <section><h3>The money</h3><ul><li>UPI code with your ID and the exact amount</li><li>“Customer says paid” stays separate from “Paid” until you check</li><li>Cash on delivery, on or off</li><li>Delivery charge, free delivery above an amount, smallest order</li><li>Coupons with a last date, a limit and a minimum order</li></ul></section>
    <section><h3>The rest of the day</h3><ul><li>Visits, orders and the products people look at most</li><li>Ready words for your status, bio and the “price?” reply</li><li>QR poster for the counter or an exhibition stall</li><li>Pause orders when you travel, with a note for customers</li></ul></section>
  </div>
</div></section>

<section class="print sec"><div class="wrap">
  <div><h2>For the buyer who still wants a PDF</h2>
    <p class="lead">Wholesale buyers, boutiques and your mausi all ask for “the catalogue”. Print or save one from the same products, always with today's prices.</p>
    <p>Hide the prices with one tap before you send it to resellers. A QR code on the first page brings them back to your shop.</p></div>
  <div class="pic"><img src="<?= $pic('pdf') ?>" width="794" height="1000" loading="lazy" alt="Printed catalogue page with bedsheets and cushion covers, prices and a QR code"></div>
</div></section>

<section class="sec"><div class="wrap not">
  <div><h2>When you should use something else</h2><p class="lead" style="margin-top:16px">We would rather tell you now than after you have added fifty products.</p></div>
  <ul>
    <li><b>You need card payments or EMI</b>Customers can pay by UPI or cash. There is no card gateway.</li>
    <li><b>You want couriers booked for you</b>You book your own courier and add the tracking number.</li>
    <li><b>You count stock by the piece</b>A product or size is in stock or sold out. There is no piece count and no link to billing software.</li>
    <li><b>Five people need separate logins</b>Each shop has one login.</li>
  </ul>
</div></section>

<section class="sec" id="guides" style="padding-top:0"><div class="wrap">
  <h2>Things nobody tells a new seller</h2>
  <p class="lead">Free guides, whether or not you use ecatalogue. No sign-up.</p>
  <?php guide_list($guides); ?>
</div></section>

<section class="sec" style="padding-top:0"><div class="wrap">
  <h2>Questions people ask us first</h2>
  <div class="faq"><?php foreach ($faq as $i => [$q, $a]): ?><details <?= $i ? '' : 'open' ?>><summary><?= h($q) ?></summary><p><?= h($a) ?></p></details><?php endforeach; ?></div>
</div></section>

<section class="end sec"><div class="wrap">
  <h2>Put up five products tonight. Share the link tomorrow.</h2>
  <?php name_form('shop2'); ?>
</div></section>
</main>
<?php site_foot();
