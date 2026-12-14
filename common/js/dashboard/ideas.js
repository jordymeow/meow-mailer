// "Ideas for this site": when an active plugin does a job one of ours does well, the dashboard offers
// ours, once, with a "Not for me" that hides it for good on this site (option meowapps_dismissed_ideas,
// through the ideas_dismissed / ideas_dismiss routes).
// Only on this page, never as a notice. Each entry: the competitors' folder slugs (wp.org slugs checked
// 12-2026, plus the folders of standalone paid versions), ours, why, and a better why for some of them.
// Order = priority: at most three ideas show.
// Left out on purpose: Phoenix Media Rename (Media File Renamer's readme recommends it, "we are friends"),
// EWWW and ShortPixel (partners), WP-Optimize (caching first, the database is a side job), Jetpack and
// the WordPress MCP Adapter, and every plugin with a few hundred installs.

const IDEAS = [
  {
    ours: 'meow-mailer',
    name: 'Meow Mailer',
    from: { 'wp-mail-smtp': 'WP Mail SMTP', 'wp-mail-smtp-pro': 'WP Mail SMTP Pro', 'easy-wp-smtp': 'Easy WP SMTP',
      'mailgun': 'Mailgun for WordPress', 'fluent-smtp': 'FluentSMTP', 'post-smtp': 'Post SMTP', 'gosmtp': 'GoSMTP',
      'suremails': 'SureMail', 'site-mailer': 'Site Mailer', 'wp-smtp': 'Solid Mail', 'smtp-mailer': 'SMTP Mailer',
      'gmail-smtp': 'Gmail SMTP', 'wp-ses': 'WP Offload SES', 'wp-mail-logging': 'WP Mail Logging',
      'check-email': 'Check & Log Email', 'email-log': 'Email Log' },
    why: 'Every provider, a real email log with resend, a fallback provider and failure alerts. All free.',
    whyFrom: {
      'wp-mail-smtp': 'Copies your provider and credentials over in one click. Then: email log, resend, fallback and failure alerts, all free.',
      'wp-mail-smtp-pro': 'Copies your provider and credentials over in one click. Email log, fallback and failure alerts are free.',
      'easy-wp-smtp': 'Copies your provider and credentials over in one click. Then: email log, resend, fallback and failure alerts, all free.',
      'mailgun': 'Copies your Mailgun settings over in one click, and adds an email log, a fallback and failure alerts.',
      'wp-mail-logging': 'The email log you have, plus sending through your provider, resend and failure alerts. Free.',
      'check-email': 'The email log you have, plus sending through your provider, resend and failure alerts. Free.',
      'email-log': 'The email log you have, plus sending through your provider, resend and failure alerts. Free.',
    },
  },
  {
    ours: 'database-cleaner',
    name: 'Database Cleaner',
    from: { 'advanced-database-cleaner': 'Advanced Database Cleaner', 'advanced-database-cleaner-pro': 'Advanced Database Cleaner Pro',
      'wp-sweep': 'WP-Sweep', 'wp-dbmanager': 'WP-DBManager', 'rvg-optimize-database': 'Optimize Database' },
    why: 'Built for big databases: revisions, transients, orphaned data and heavy autoloaded options, in batches that never time out.',
  },
  {
    ours: 'meow-affiliates',
    name: 'Meow Affiliates',
    from: { 'affiliate-wp': 'AffiliateWP', 'slicewp': 'SliceWP', 'affiliates-manager': 'Affiliates Manager',
      'yith-woocommerce-affiliates': 'YITH Affiliates', 'affiliates': 'Affiliates', 'affiliate-for-woocommerce': 'Affiliate for WooCommerce' },
    why: 'A free affiliate program for WooCommerce and Easy Digital Downloads, with nothing leaving your site.',
    whyFrom: {
      'affiliate-wp': 'Free, and imports everything from AffiliateWP with the same IDs: the links already shared keep working.',
    },
  },
  {
    ours: 'ai-engine',
    name: 'AI Engine',
    from: { 'vibe-ai': 'Vibe AI', 'royal-mcp': 'Royal MCP', 'gpt3-ai-content-generator': 'AI Puffer', 'getgenie': 'GetGenie',
      'mxchat-basic': 'MxChat', 'chatbot': 'WPBot' },
    why: 'A free MCP server with more than 140 tools (most changes undo in one click) and a chatbot that knows your site.',
    whyFrom: {
      'mxchat-basic': 'A chatbot that knows your site, with your own knowledge base, plus a free MCP server for Claude and ChatGPT.',
      'chatbot': 'A chatbot that knows your site, with your own knowledge base, plus a free MCP server for Claude and ChatGPT.',
    },
  },
  {
    ours: 'wp-retina-2x',
    name: 'Perfect Images',
    from: { 'regenerate-thumbnails': 'Regenerate Thumbnails', 'force-regenerate-thumbnails': 'Force Regenerate Thumbnails',
      'regenerate-thumbnails-advanced': 'reGenerate Thumbnails Advanced', 'image-regenerate-select-crop': 'Image Regenerate & Select Crop',
      'simple-image-sizes': 'Simple Image Sizes', 'webp-express': 'WebP Express', 'webp-converter-for-media': 'Converter for Media' },
    why: 'Thumbnails, image sizes, Retina, WebP and AVIF, in one place.',
  },
  {
    ours: 'meow-gallery',
    name: 'Meow Gallery',
    from: { 'nextgen-gallery': 'NextGEN Gallery', 'envira-gallery-lite': 'Envira Gallery', 'envira-gallery': 'Envira Gallery',
      'foogallery': 'FooGallery', 'modula-best-grid-gallery': 'Modula', 'photo-gallery': 'Photo Gallery by 10Web',
      'robo-gallery': 'Robo Gallery', 'gallery-by-supsystic': 'Supsystic Gallery', 'portfolio-filter-gallery': 'Portfolio Filter Gallery',
      'gallery-plugin': 'Gallery by BestWebSoft', 'wp-photo-album-plus': 'WP Photo Album Plus', 'simply-gallery-block': 'SimpLy Gallery' },
    why: 'Fast, beautiful layouts that use your Media Library as it is. Light, no bloat.',
  },
  {
    ours: 'meow-lightbox',
    name: 'Meow Lightbox',
    from: { 'responsive-lightbox': 'Responsive Lightbox', 'simple-lightbox': 'Simple Lightbox', 'easy-fancybox': 'Firelight Lightbox',
      'foobox-image-lightbox': 'FooBox', 'fancybox-for-wordpress': 'FancyBox for WordPress', 'lightbox-photoswipe': 'Lightbox with PhotoSwipe',
      'wp-jquery-lightbox': 'LightPress Lightbox', 'wp-lightbox-2': 'WP Lightbox 2', 'gallery-lightbox-slider': 'Gallery Lightbox' },
    why: 'A fast, clean lightbox that can also show the EXIF data and the map of your photos.',
  },
  {
    ours: 'code-engine',
    name: 'Code Engine',
    from: { 'code-snippets': 'Code Snippets', 'code-snippets-pro': 'Code Snippets Pro', 'insert-headers-and-footers': 'WPCode',
      'wpcode-premium': 'WPCode Pro', 'insert-php': 'Woody Code Snippets', 'easy-code-manager': 'FluentSnippets',
      'insert-php-code-snippet': 'Insert PHP Code Snippet' },
    why: 'Your snippets, plus functions your AI assistant can call, scheduled runs and REST endpoints.',
  },
  {
    ours: 'social-engine',
    name: 'Social Engine',
    from: { 'blog2social': 'Blog2Social', 'tweet-old-post': 'Revive Social', 'social-networks-auto-poster-facebook-twitter-g': 'NextScripts',
      'nelio-content': 'Nelio Content' },
    why: 'Schedule posts to X, Facebook, Instagram, LinkedIn and Mastodon from your own site. No middleman, no monthly fee.',
  },
  {
    ours: 'media-file-renamer',
    name: 'Media File Renamer',
    from: { 'file-renaming-on-upload': 'Rename Media Files' },
    why: 'Renames any file at any time, updates every link to it, and keeps the title and ALT text in sync, with AI if you like.',
  },
  {
    ours: 'gallery-custom-links',
    name: 'Gallery Custom Links',
    from: { 'wp-gallery-custom-links': 'WP Gallery Custom Links' },
    why: 'The same idea, still maintained: link each gallery image to a page, a product or another site.',
  },
  {
    ours: 'seo-engine',
    name: 'SEO Engine',
    from: { 'wordpress-seo': 'Yoast SEO', 'wordpress-seo-premium': 'Yoast SEO Premium', 'seo-by-rank-math': 'Rank Math',
      'all-in-one-seo-pack': 'All in One SEO', 'all-in-one-seo-pack-pro': 'All in One SEO Pro', 'autodescription': 'The SEO Framework',
      'wp-seopress': 'SEOPress', 'slim-seo': 'Slim SEO', 'squirrly-seo': 'Squirrly SEO', 'smartcrawl-seo': 'SmartCrawl',
      'seo-simple-pack': 'SEO SIMPLE PACK' },
    why: 'Worth a look: a lighter SEO plugin, made for AI search too, and your AI assistant can run it for you.',
    whyFrom: {
      'wordpress-seo': 'Worth a look: lighter, made for AI search too, and it imports your Yoast titles, descriptions and keywords.',
      'wordpress-seo-premium': 'Worth a look: lighter, made for AI search too, and it imports your Yoast titles, descriptions and keywords.',
      'seo-by-rank-math': 'Worth a look: lighter, made for AI search too, and it imports your Rank Math titles, descriptions and keywords.',
    },
  },
  {
    ours: 'contact-form-block',
    name: 'Contact Form Block',
    from: { 'contact-form-7': 'Contact Form 7', 'wpforms-lite': 'WPForms', 'ninja-forms': 'Ninja Forms', 'fluentform': 'Fluent Forms',
      'formidable': 'Formidable Forms', 'forminator': 'Forminator', 'everest-forms': 'Everest Forms', 'happyforms': 'Happyforms' },
    why: 'Only need a contact form? One light block, nothing to build, and it looks good right away.',
  },
];

const isInstalled = ( slug, installed ) => ['active', 'inactive'].includes( installed?.[slug] )
  || ['active', 'inactive'].includes( installed?.[`${slug}-pro`] );

// At most three, in the order above, skipping what this site already has or dismissed.
const ideasFor = ( installed, dismissed = [] ) => {
  if ( !installed ) return [];
  const out = [];
  for ( const idea of IDEAS ) {
    if ( isInstalled( idea.ours, installed ) ) continue;
    const found = Object.keys( idea.from ).find( slug => installed[slug] === 'active' );
    if ( !found || dismissed.includes( `${found}>${idea.ours}` ) ) continue;
    out.push( { ...idea, key: `${found}>${idea.ours}`, fromName: idea.from[found], why: idea.whyFrom?.[found] || idea.why } );
    if ( out.length === 3 ) break;
  }
  return out;
};

const installUrl = slug => `plugin-install.php?tab=plugin-information&plugin=${slug}`;

export { IDEAS, ideasFor, installUrl };
