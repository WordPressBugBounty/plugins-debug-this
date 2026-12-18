<?php
defined( 'ABSPATH' ) || die();

// Render the entire page to buffer to process to log all actions and filters.
ob_start();?>
<!doctype html>
<html <?php language_attributes(); ?>>
	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title> <?php esc_html_e( 'Debug This', 'debug-this' ); ?></title>
		<?php wp_head(); ?>
	</head>
	<body class="m-0 bg-gray-50 font-sans text-lg text-gray-800 antialiased dark:bg-neutral-900 dark:text-neutral-200">
		<?php // "group/app" + data-collapsed drive the collapsed sidebar through Tailwind group variants. ?>
		<div id="debug-this-app" class="debug-this group/app min-h-screen" data-collapsed="false">
			<?php // Restores the saved sidebar state before the first paint. Static string from the layout class. ?>
			<script><?php echo Debug_This_Layout::get_sidebar_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
			<?php
			// Sidebar and top bar: every dynamic value is escaped inside the layout class.
			echo Debug_This_Layout::render_sidebar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<div class="transition-[padding] duration-200 md:ps-[max(15vw,300px)] md:group-data-[collapsed=true]/app:ps-16">
				<?php echo Debug_This_Layout::render_topbar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<main class="debug mx-auto w-[90%] py-4 md:py-6">
					%DEBUG%
				</main>
			</div>
			<script>
		var anchors = document.querySelectorAll('a[href^="#"]')
		for (var i = 0; i < anchors.length; i++) {
			anchors[i].addEventListener('click', function(e) {
				e.preventDefault();
				var h = this.hash.substr(1)
				var target = document.getElementsByName(h)[0]
				var top = target.offsetTop;
				window.scrollTo(0, top);

				if (history.pushState) {
					history.pushState(null, '', this.hash);
				} else {
					location.hash = this.hash;
				}
			})
		}
	</script>
			<?php wp_footer(); ?>
		</div>
	</body>
</html>
<?php
$html = ob_get_contents();
ob_get_clean();

// Render debug_this action buffer.
ob_start();
do_action( 'debug_this', Debug_This::$mode );
$debug = ob_get_contents();
ob_get_clean();

// Output HTML with included $debug markup.
$html = str_replace( '%DEBUG%', $debug, $html );

//phpcs:ignore
echo $html;
