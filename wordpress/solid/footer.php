
</main>
<?php
echo solid_footer(); // phpcs:ignore
echo "\n" . solid_menu_panel(); // phpcs:ignore
echo "\n" . solid_search_panel() . "\n"; // phpcs:ignore
// Pages without the newsletter section get it as a pop-up, so every Subscribe link works.
if ( empty( $GLOBALS['solid_has_newsletter'] ) ) {
	echo '<div class="subov" id="subscribe" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Subscribe to The SOLID Brief"><div class="subov__in"><button class="icon-btn subov__x" type="button" data-subscribe-close aria-label="Close">' . solid_icon( 'close' ) . '</button>' . solid_newsletter() . '</div></div>' . "\n"; // phpcs:ignore
}
wp_footer();
?>
</body>
</html>
