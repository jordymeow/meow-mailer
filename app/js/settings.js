const prefix = window.mwmail.prefix;
const domain = window.mwmail.domain;
const restUrl = window.mwmail.rest_url.replace(/\/+$/, "");
const apiUrl = window.mwmail.api_url.replace(/\/+$/, "");
const pluginUrl = window.mwmail.plugin_url.replace(/\/+$/, "");
const restNonce = window.mwmail.rest_nonce;
const options = window.mwmail.options;
const network = window.mwmail.network || {};
const secretMask = window.mwmail.secret_mask || '';
const importer = window.mwmail.importer || [];
const wpMailOwner = window.mwmail.wp_mail_owner || null;
const siteDomain = window.mwmail.site_domain || '';
const security = window.mwmail.security || {};
const events = window.mwmail.events || {};

export { prefix, domain, apiUrl, restUrl, pluginUrl, restNonce, options, network, secretMask, importer, wpMailOwner, siteDomain, security, events };
