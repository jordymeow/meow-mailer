// The Meow plugins the dashboard knows about: name, icon, colours and a few words on what each one is
// for. Installed plugins report their real state from PHP (see Bento.js); this catalog fills in the
// ones that are not installed. `colors` paint the plugin's tile on the dashboard, picked from its
// mascot. `card` marks the plugins with something to say about the site.

// The icons as WordPress.org serves them now, from its plugins API ("icons"). Keep the ?rev: without it
// the CDN kept serving years-old icons (12-2026, the new AI Engine, SEO Engine, Code Engine, Database
// Cleaner and Meow Mailer cats are SVGs, and the PNG path still showed the old drawings). When a
// plugin gets a new icon, copy its new URL here.
const ICONS = {
  'ai-engine': 'https://ps.w.org/ai-engine/assets/icon.svg?rev=3789708',
  'seo-engine': 'https://ps.w.org/seo-engine/assets/icon.svg?rev=3789710',
  'code-engine': 'https://ps.w.org/code-engine/assets/icon.svg?rev=3789882',
  'media-cleaner': 'https://ps.w.org/media-cleaner/assets/icon-256x256.png?rev=2791576',
  'database-cleaner': 'https://ps.w.org/database-cleaner/assets/icon.svg?rev=3790566',
  'wp-retina-2x': 'https://ps.w.org/wp-retina-2x/assets/icon-256x256.png?rev=2597316',
  'media-file-renamer': 'https://ps.w.org/media-file-renamer/assets/icon-256x256.png?rev=2791577',
  'meow-gallery': 'https://ps.w.org/meow-gallery/assets/icon-256x256.png?rev=2791571',
  'meow-lightbox': 'https://ps.w.org/meow-lightbox/assets/icon-256x256.gif?rev=3004933',
  'wplr-sync': 'https://ps.w.org/wplr-sync/assets/icon-256x256.png?rev=1939787',
  'contact-form-block': 'https://ps.w.org/contact-form-block/assets/icon-256x256.png?rev=2548148',
  'meow-mailer': 'https://ps.w.org/meow-mailer/assets/icon.svg?rev=3789712',
  'social-engine': 'https://ps.w.org/social-engine/assets/icon-256x256.png?rev=2791578',
  'gallery-custom-links': 'https://ps.w.org/gallery-custom-links/assets/icon-256x256.png?rev=2588900',
  'meow-affiliates': 'https://ps.w.org/meow-affiliates/assets/icon-256x256.png?rev=3848594',
};
const icon = slug => ICONS[slug] || `https://ps.w.org/${slug}/assets/icon-256x256.png`;

const PLUGINS = {
  'ai-engine': {
    colors: ['#7a5cf0', '#3d38a8'],
    card: true,
    name: 'AI Engine',
    icon: icon('ai-engine'),
    role: 'gives your site a brain',
    desc: "Your all-in-one AI suite for WordPress: chatbots, content generation, APIs and full REST support.",
    features: ['Chatbots & Assistants', 'Content Generation', 'AI Forms & Images', 'MCP + REST API'],
  },
  'seo-engine': {
    colors: ['#f29b38', '#d9572b'],
    card: true,
    name: 'SEO Engine',
    icon: icon('seo-engine'),
    role: 'makes you findable',
    desc: "Tune your content for classic SEO and AI assistants, while staying fast and simple.",
    features: ['Live Content Score', 'AI Suggestions', 'Sitemaps & Schema', 'AI Bot Analytics'],
  },
  'code-engine': {
    colors: ['#33568f', '#1b2c55'],
    name: 'Code Engine',
    icon: icon('code-engine'),
    role: 'lets you bend the rules',
    desc: "Manage and run snippets, custom functions and integrations directly from WordPress.",
    features: ['PHP & JS Snippets', 'Functions as AI Tools', 'Scheduled Runs', 'REST Endpoints'],
  },
  'meow-gallery': {
    colors: ['#f07a5a', '#c9483b'],
    name: 'Meow Gallery',
    icon: icon('meow-gallery'),
    role: 'shows off your photos',
    desc: "Beautiful, fast galleries with plenty of layouts. A lightweight alternative to bloated plugins.",
    features: ['Tiles, Masonry, Justified', 'Gallery Block', 'Retina & Lazy Load', 'No Bloat'],
  },
  'meow-lightbox': {
    colors: ['#4b5568', '#262d3b'],
    name: 'Meow Lightbox',
    icon: icon('meow-lightbox'),
    role: 'opens them beautifully',
    desc: "A sleek, performant lightbox with full EXIF support.",
    features: ['EXIF & GPS Maps', 'Two Engines', 'Fully Responsive', 'Photographer Ready'],
  },
  'wp-retina-2x': {
    colors: ['#22b8c9', '#157f9c'],
    card: true,
    name: 'Perfect Images',
    icon: icon('wp-retina-2x'),
    role: 'keeps every image sharp',
    desc: "Retina-ready imagery: manage, optimize and replace every image on your site.",
    features: ['Image Size Control', 'Bulk Regenerate', 'Retina Support', 'WebP & AVIF'],
  },
  'wplr-sync': {
    colors: ['#d9a441', '#a8741c'],
    name: 'Photo Engine',
    icon: icon('wplr-sync'),
    role: 'organizes your library',
    desc: "Organize photos in folders and collections. Sync with Lightroom and speed up your workflow.",
    features: ['Folders & Collections', 'Lightroom Sync', 'Galleries from Collections', 'Total Synchronization'],
  },
  'media-cleaner': {
    colors: ['#2b8a7c', '#1f5d7a'],
    card: true,
    name: 'Media Cleaner',
    icon: icon('media-cleaner'),
    role: 'takes out the trash',
    desc: "Detect and remove orphan files, unused entries and broken references from your library.",
    features: ['Orphan Detection', 'Safe Internal Trash', 'Builder-Aware Scan', 'MCP Support'],
  },
  'database-cleaner': {
    colors: ['#3fa0d8', '#1f6fb0'],
    card: true,
    name: 'Database Cleaner',
    icon: icon('database-cleaner'),
    role: 'slims down your database',
    desc: "A friendly UI for trimming your database, even when it's grown huge.",
    features: ['Easy & Expert Modes', 'One-Click Cleaning', 'Handles Huge Databases', 'Size History'],
  },
  'media-file-renamer': {
    colors: ['#9b6ce0', '#6a3fb8'],
    card: true,
    name: 'Media File Renamer',
    icon: icon('media-file-renamer'),
    role: 'names your files properly',
    desc: "Rename and move files manually, automatically or with AI, one by one or in bulk.",
    features: ['AI Vision Naming', 'Bulk Renaming', 'Metadata Sync', 'Automatic Redirects'],
  },
  'contact-form-block': {
    colors: ['#e35d6a', '#b33449'],
    name: 'Contact Form Block',
    icon: icon('contact-form-block'),
    role: 'lets people write to you',
    desc: "A simple, fast and efficient contact form. Exactly what you need, nothing more.",
    features: ['Gutenberg Block', 'No JS, No CSS', 'ReCAPTCHA Ready', 'Shortcode Too'],
    // Free only: its product page offers a download and no upgrade.
    freeOnly: true,
  },
  'meow-mailer': {
    colors: ['#f0b429', '#c9860c'],
    name: 'Meow Mailer',
    icon: icon('meow-mailer'),
    role: 'gets your email delivered',
    desc: "Your essential, simple and honest SMTP plugin. Pick a provider once, and see every email.",
    features: ['SMTP & Provider APIs', 'Full Email Log, Free', 'Automatic Fallback', 'Failure Alerts'],
    // No paid tier exists: meowapps.com/meow-mailer/ says so in as many words.
    freeOnly: true,
  },
  'social-engine': {
    colors: ['#f28cb0', '#c4507f'],
    name: 'Social Engine',
    icon: icon('social-engine'),
    role: 'posts everywhere for you',
    desc: "Schedule and automate posts across every network you care about. Free and unlimited.",
    features: ['Visual Calendar', 'Six Networks', 'Self-Hosted', 'No Subscription'],
  },
  'gallery-custom-links': {
    colors: ['#c98634', '#9a5419'],
    name: 'Gallery Custom Links',
    icon: icon('gallery-custom-links'),
    role: 'links your gallery images',
    desc: "Link each gallery image anywhere: a page, a product, an external site.",
    features: ['Links per Image', 'Works with Any Gallery', 'Buttons on Images', 'No Bloat'],
  },
};

// A plugin counts as installed when either its free or its Pro folder is there.
const getInstallState = ( slug, installed ) => {
  if ( !installed ) return null;
  let bestState = null;
  for ( const cand of [slug, `${slug}-pro`] ) {
    const state = installed[cand];
    if ( state === 'active' ) return 'active';
    if ( state === 'inactive' ) bestState = 'inactive';
  }
  return bestState;
};

const freeUrl = slug => `https://wordpress.org/plugins/${slug}/`;
const proUrl = slug => `https://meowapps.com/${slug}/`;

export { PLUGINS, getInstallState, freeUrl, proUrl, icon };
