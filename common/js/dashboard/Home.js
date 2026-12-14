// Home: one bento (Bento.js). The site's own problems open it, then a tile per plugin, the ideas, and
// the Meow plugins this site doesn't have.

import React, { useMemo } from 'react';
import { Bento } from './Bento';
import { PLUGINS } from './plugins';
import { siteChecks, problemsByOwner, PROBLEM_WORDS } from './facts';
import { ideasFor } from './ideas';

const HEALTH_TAB = 'admin.php?page=meowapps-main-menu&nekoTab=health';
const ERRORS_TAB = 'admin.php?page=meowapps-main-menu&nekoTab=errors';
const TONE_RANK = { bad: 0, warning: 1 };

const iconOf = ( slug ) => slug ? PLUGINS[slug.replace( /-pro$/, '' )]?.icon : null;

// What the site itself needs: this week's fatal errors, then HTTPS, debug mode and the like. Each
// plugin's own ask (an update, a license, a to-do) is on its tile, so it isn't repeated here.
const buildSiteItems = ( site, problems ) => {
  const items = [];
  for ( const source of problemsByOwner( problems || [] ) ) {
    if ( source.fatal ) {
      items.push( { tone: 'bad', icon: iconOf( source.owner ),
        text: `${source.name}: ${source.fatal} fatal ${source.fatal === 1 ? 'error' : 'errors'} this week`,
        action: { label: 'See', url: ERRORS_TAB } } );
    }
  }
  for ( const check of siteChecks( site ) ) {
    if ( check.tone === 'warning' || check.tone === 'bad' ) {
      items.push( { tone: check.tone, text: `${check.label}: ${check.word || PROBLEM_WORDS[check.key] || check.value}`, title: check.note, action: { label: 'Details', url: HEALTH_TAB } } );
    }
  }
  return items.sort( ( a, b ) => TONE_RANK[a.tone] - TONE_RANK[b.tone] );
};

const Home = ( { installedPlugins, site, problems, dismissedIdeas, onDismissIdea } ) => {
  const siteItems = useMemo( () => buildSiteItems( site, problems ), [site, problems] );
  const ideas = useMemo( () => ideasFor( installedPlugins, dismissedIdeas || [] ), [installedPlugins, dismissedIdeas] );
  return (
    <Bento installedPlugins={installedPlugins} ideas={ideas} onDismissIdea={onDismissIdea}
      siteItems={siteItems} loading={problems === undefined} />
  );
};

export { Home };
