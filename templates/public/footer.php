</main>
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <a class="brand footer-brand" href="<?= e(url('home')) ?>"><span class="brand-mark">A</span><span><strong><?= e(setting('shop_name', 'آریا')) ?></strong><small><?= e(setting('shop_tagline', '')) ?></small></span></a>
                <p class="footer-about"><?= e(setting('shop_about', '')) ?></p>
            </div>
            <div class="col-6 col-lg-2"><h3>دسترسی سریع</h3><a href="<?= e(url('booking')) ?>">رزرو نوبت</a><a href="<?= e(url('track')) ?>">پیگیری نوبت</a><a href="<?= e(url('blog')) ?>">مقالات آموزشی</a></div>
            <div class="col-6 col-lg-3"><h3>ارتباط با ما</h3><p><i class="bi bi-geo-alt"></i> <?= e(setting('shop_address', '')) ?></p><p><i class="bi bi-telephone"></i> <?= e(setting('shop_phone', '')) ?></p><a href="mailto:<?= e(setting('shop_email', '')) ?>"><?= e(setting('shop_email', '')) ?></a></div>
            <div class="col-lg-3"><h3>ما را دنبال کنید</h3><div class="social-links">
                <?php foreach (['instagram' => 'bi-instagram', 'telegram' => 'bi-telegram', 'whatsapp' => 'bi-whatsapp', 'aparat' => 'bi-play-btn'] as $network => $icon): if (setting('social_' . $network, '') !== ''): ?><a href="<?= e(setting('social_' . $network)) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($network) ?>"><i class="bi <?= e($icon) ?>"></i></a><?php endif; endforeach; ?>
            </div><button class="btn btn-outline-light btn-sm mt-3" id="installApp" type="button"><i class="bi bi-phone"></i> نصب روی گوشی</button></div>
        </div>
        <div class="footer-bottom"><span>© <?= e(fa_digits(date('Y'))) ?> <?= e(setting('shop_name', 'آریا')) ?> — تمامی حقوق محفوظ است.</span><a href="<?= e(admin_url('login')) ?>">ورود مدیریت</a></div>
    </div>
</footer>
</body>
</html>
