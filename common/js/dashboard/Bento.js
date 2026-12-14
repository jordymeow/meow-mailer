// The Home's plugins as a bento (Jordy, 12-12: the cards were "bland, very verbose"): one coloured
// tile per installed plugin, its mascot big and tilted off the corner, one line and one number at
// most. The plugin with a number to show gets the big tile, the ones asking for something a wide one,
// the calm ones a small one. Then the ideas, then the Meow plugins this site doesn't have yet.
// Installed plugins report from PHP (MeowKit_Admin::status_row, embedded as #meow-common-status, fed
// by '<prefix>_meowapps_status'); plugins.js knows the rest.

import React, { useMemo } from 'react';
import Styled from 'styled-components';
import { PLUGINS, getInstallState, freeUrl, icon } from './plugins';
import { installUrl } from './ideas';
import { NekoIcon } from '@neko-ui';
import { MUTED, tileKit, tileColors } from './ui';
import { HeartIcon } from './icons';

const readStatus = () => {
  try {
    // An older copy (plugins-common ac9cbeb) also prints this block inside the page; the newest one
    // comes last, from the footer.
    const all = document.querySelectorAll( '#meow-common-status' );
    const el = all.length ? all[all.length - 1] : null;
    const rows = el ? JSON.parse( el.textContent ) : [];
    return Array.isArray( rows ) ? rows : [];
  }
  catch ( e ) {
    return [];
  }
};

const SEVERITY_RANK = { error: 0, warning: 1, info: 2 };

// The plugin's own word wins; otherwise its to-dos, an update or an inactive license decide.
const tileState = ( row ) => {
  if ( ['good', 'warning', 'bad'].includes( row.state ) ) {
    return row.state;
  }
  const todos = row.todos || [];
  if ( todos.some( t => t.severity === 'error' ) ) {
    return 'bad';
  }
  if ( todos.some( t => t.severity === 'warning' ) || row.behind || ( row.pro && row.license !== 'active' ) ) {
    return 'warning';
  }
  return 'good';
};

// The one line a tile says: an update, else the most urgent to-do, else an inactive Pro license, else
// the plugin's note, else that all is well.
const tileLine = ( row ) => {
  if ( row.behind && row.latest ) {
    return { text: `${row.version} → ${row.latest}`, action: row.action };
  }
  const todos = [...( row.todos || [] )].sort( ( a, b ) =>
    ( SEVERITY_RANK[a.severity] ?? 2 ) - ( SEVERITY_RANK[b.severity] ?? 2 ) );
  if ( todos[0] && todos[0].severity !== 'info' ) {
    return { text: todos[0].text, action: todos[0].action };
  }
  if ( row.pro && row.license !== 'active' ) {
    return { text: 'License not active', action: row.license_action };
  }
  if ( row.note ) {
    return { text: row.note };
  }
  if ( todos[0] ) {
    return { text: todos[0].text, action: todos[0].action };
  }
  return { text: 'All good', calm: true };
};

const StyledBento = Styled.div`
  .bento {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    grid-auto-rows: 150px;
    grid-auto-flow: dense;
    gap: 14px;

    @media (max-width: 1100px) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    @media (max-width: 600px) {
      grid-template-columns: 1fr;
      .tile.wide, .tile.big, .tile.more { grid-column: span 1; }
    }
  }

  ${tileKit}

  .tile.wide, .tile.span-2 { grid-column: span 2; }
  .tile.big { grid-column: span 2; grid-row: span 2; }
  .tile.span-3 { grid-column: span 3; }
  .tile.span-4 { grid-column: span 4; }
  @media (max-width: 1100px) { .tile.span-3, .tile.span-4 { grid-column: span 2; } }
  .tile.quiet { --c1: #8b93a7; --c2: #5f677b; }

  /* What kind of tile it is, written up the left edge (Jordy, 12-12): Needs you (or Website when
     all is well), Installed, Recommended, Discover. Reads at a glance without a line of text. */
  .tile { padding-left: 50px; }
  .band {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(0, 0, 0, 0.12);
    span {
      writing-mode: vertical-rl;
      transform: rotate(180deg);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 0.16em;
      text-transform: uppercase;
      white-space: nowrap;
      opacity: 0.92;
    }
  }
  .tile.idea .band { background: #efeaff; color: #6b5fc7; }
  .tile.more .band { background: #f1f3f8; color: ${MUTED}; }

  .wide .mascot { width: 140px; height: 140px; }
  .big .mascot { width: 250px; height: 250px; right: -26px; bottom: -36px; border-radius: 56px; }
  .big .sub { max-width: 55%; }
  .big .num { font-size: 68px; }
  .big .deco { width: 230px; height: 230px; right: -30px; bottom: -40px; }

  .pro {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    padding: 2px 6px;
    border-radius: 5px;
    background: rgba(255, 255, 255, 0.22);
  }

  /* The site's own problems (HTTPS, debug, fatal errors), on the tile that opens the Bento. */
  .site-list { display: flex; flex-direction: column; gap: 6px; margin-top: 10px; max-width: 78%; }
  .site-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 7px 12px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 13px;
    img { width: 20px; height: 20px; border-radius: 5px; flex: none; }
    svg { flex: none; }
    span { flex: 1; min-width: 0; }
    a { color: #fff; font-weight: 700; text-decoration: none; white-space: nowrap; }
    a:hover { text-decoration: underline; }
  }
  .site-more { font-size: 12.5px; opacity: 0.9; color: #fff; }

  /* An idea: white, dashed, ours as the mascot. */
  .tile.idea {
    color: var(--neko-font-color);
    background: #fff;
    /* A real border, not an inset shadow: the band on the left would paint over a shadow. */
    border: 2px solid #d9d0ff;
    .name { color: #5a49c9; }
    .sub { color: ${MUTED}; opacity: 1; }
    .mascot { filter: none; opacity: 0.95; }
    .idea-actions { display: flex; align-items: center; gap: 14px; margin-top: auto; }
    .go { margin-top: 0; background: #efeaff; color: #5a49c9; &:hover { background: #e2dbff; color: #5a49c9; } }
    button {
      font: inherit;
      font-size: 12.5px;
      padding: 0;
      border: 0;
      background: none;
      color: ${MUTED};
      cursor: pointer;
      &:hover { text-decoration: underline; }
    }
  }

  /* The Meow plugins this site doesn't have: faces, a click away from their page. */
  .tile.more {
    color: var(--neko-font-color);
    background: #fff;
    .faces { display: flex; gap: 12px; margin-top: auto; overflow: hidden; }
    .faces a {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
      width: 84px;
      flex: none;
      color: ${MUTED};
      text-decoration: none;
      font-size: 11px;
      line-height: 1.2;
      text-align: center;
    }
    .faces a span { width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .faces img { display: block; width: 46px; height: 46px; border-radius: 12px; transition: transform 0.2s; }
    .faces a:hover, .faces a:focus-visible { color: var(--neko-main-color); }
    .faces a:hover img, .faces a:focus-visible img { transform: translateY(-2px); }
    .faces a.more-count {
      justify-content: center;
      width: 46px;
      height: 46px;
      border-radius: 12px;
      background: #f1f3f8;
      font-size: 13px;
      font-weight: 700;
      color: var(--neko-main-color);
    }
  }
`;

const hasMetric = ( row ) => !!row?.metric && parseFloat( String( row.metric.value ).replace( /,/g, '' ) ) !== 0;

const Band = ( { children } ) => <div className="band"><span>{children}</span></div>;

const Link = ( { action, className = 'go' } ) => action?.url
  ? <a className={className} href={action.url}
    {...( action.external && { target: '_blank', rel: 'noopener noreferrer' } )}>{action.label}</a>
  : null;

const PluginTile = ( { slug, plugin, row, state, size } ) => {
  const style = { '--c1': plugin.colors?.[0] || '#5f78c9', '--c2': plugin.colors?.[1] || '#3a4f99' };
  const mascot = <img className="mascot" src={plugin.icon} alt="" />;
  const name = <div className="name">{plugin.name}{row?.pro && <span className="pro">PRO</span>}</div>;

  if ( !row ) {
    return (
      <div className={`tile ${size} quiet`} style={style}>
        <Band>Installed</Band>
        {name}
        <div className="sub">{state === 'inactive' ? 'Installed, not active' : 'Update it to see its status here'}</div>
        {mascot}
      </div>
    );
  }

  const line = tileLine( row );
  // A zero ("0 MB to free") is good news, not a number to shout: the tile says it in words instead.
  const metric = hasMetric( row ) ? row.metric : null;
  return (
    <div className={`tile ${size}`} style={style} title={tileState( row ) === 'good' ? 'All good' : 'Needs a look'}>
      <Band>Installed</Band>
      {name}
      {size === 'big' && metric ? <>
        <div className="sub">{line.text}</div>
        <div className="num">{metric.value}<small>{metric.label}</small></div>
        <Link action={line.action} />
      </> : size === 'small' ? <>
        <div className="sub">{row.version}</div>
        {line.calm
          ? <div className="word">{line.text}</div>
          : metric ? <div className="num">{metric.value}<small>{metric.label}</small></div>
            : <div className="sub">{line.text}</div>}
      </> : line.calm ? <>
        <div className="sub">{row.version}</div>
        <div className="word">{line.text}</div>
      </> : <>
        <div className="sub">{line.text}</div>
        {line.action ? <Link action={line.action} />
          : metric && <div className="num">{metric.value}<small>{metric.label}</small></div>}
      </>}
      {mascot}
    </div>
  );
};

// The site itself (HTTPS, debug, scheduled tasks, fatal errors this week): green and small when all
// is well, else red and as big as its list. At most four lines, the rest is on Health.
const SITE_MAX = 4;
const siteSize = ( items ) => items.length === 0 ? 'small' : ( items.length <= 2 ? 'wide' : 'big' );

const SiteTile = ( { items, loading } ) => {
  const size = siteSize( items );
  if ( !items.length ) {
    return (
      <div className="tile small" style={tileColors( loading ? 'none' : 'good' )}>
        <Band>Website</Band>
        <div className="name">Your site</div>
        <div className="word">{loading ? 'Checking…' : 'All good'}</div>
        <HeartIcon className="deco" size={120} />
      </div>
    );
  }
  // Red whenever something needs the owner, warning or not (Jordy, 12-12): orange read as "fine-ish".
  return (
    <div className={`tile ${size}`} style={tileColors( 'bad' )}>
      <Band>Needs you</Band>
      <div className="name">Your site</div>
      <div className="sub">{items.length === 1 ? '1 thing needs you' : `${items.length} things need you`}</div>
      <div className="site-list">
        {items.slice( 0, SITE_MAX ).map( ( item, i ) => (
          <div className="site-item" key={i} title={item.title}>
            {item.icon ? <img src={item.icon} alt="" />
              : <NekoIcon raw icon={item.tone === 'bad' ? 'alert-circle' : 'warning'} width={16} height={16} />}
            <span>{item.text}</span>
            <Link action={item.action} className="" />
          </div>
        ) )}
        {items.length > SITE_MAX && (
          <a className="site-more" href="admin.php?page=meowapps-main-menu&nekoTab=health">and {items.length - SITE_MAX} more</a>
        )}
      </div>
      <HeartIcon className="deco" size={size === 'big' ? 230 : 120} />
    </div>
  );
};

const Bento = ( { installedPlugins, ideas = [], onDismissIdea, siteItems = [], loading } ) => {
  const reported = useMemo( readStatus, [] );

  const { tiles, absent } = useMemo( () => {
    const bySlug = Object.fromEntries( reported.map( r => [r.slug, r] ) );
    const present = [];
    const absent = [];
    Object.entries( PLUGINS ).forEach( ( [slug, plugin] ) => {
      const row = bySlug[slug];
      const state = row ? 'active' : getInstallState( slug, installedPlugins );
      ( state ? present : absent ).push( { slug, plugin, row, state } );
    } );
    // The first plugin with a number to show gets the big tile; asking for something earns a wide one.
    const hero = present.find( e => hasMetric( e.row ) );
    const sized = present.map( e => {
      if ( e === hero ) return { ...e, size: 'big' };
      const asks = e.row && ( tileState( e.row ) !== 'good' || tileLine( e.row ).action );
      return { ...e, size: asks ? 'wide' : 'small' };
    } );
    const order = { big: 0, wide: 1, small: 2 };
    sized.sort( ( a, b ) => order[a.size] - order[b.size] );
    return { tiles: sized, absent };
  }, [reported, installedPlugins] );

  // No holes in the 4-column grid: the "More" tile takes whatever the last row has left (2, 3 or
  // the whole row), and a small tile grows wide when that is the only way to even it out.
  const { tiles: laidOut, moreSpan } = useMemo( () => {
    const cells = { big: 4, wide: 2, small: 1 };
    const out = tiles.map( t => ( { ...t } ) );
    const used = () => out.reduce( ( n, t ) => n + cells[t.size], 0 ) + ideas.length * 2 + cells[siteSize( siteItems )];
    const grow = () => {
      const small = [...out].reverse().find( t => t.size === 'small' );
      if ( small ) small.size = 'wide';
      return !!small;
    };
    if ( !absent.length ) {
      while ( used() % 4 && grow() );
      return { tiles: out, moreSpan: 0 };
    }
    if ( used() % 4 === 3 ) grow();
    const left = ( 4 - used() % 4 ) % 4;
    return { tiles: out, moreSpan: left === 0 ? 4 : Math.max( left, 2 ) };
  }, [tiles, absent, ideas.length, siteItems] );

  // One row of faces with their names (grey, nameless faces said nothing, 12-12); the rest are a
  // "+N" that opens About, which lists every plugin.
  const perRow = Math.max( 3, ( moreSpan || 2 ) * 2 + ( moreSpan || 2 ) );
  const shownAbsent = absent.length > perRow ? absent.slice( 0, perRow - 1 ) : absent;
  const hiddenAbsent = absent.length - shownAbsent.length;

  return (
    <StyledBento>
      <div className="bento">
        {siteItems.length > 0 && <SiteTile items={siteItems} loading={loading} />}
        {laidOut.filter( t => t.size !== 'small' ).map( entry => <PluginTile key={entry.slug} {...entry} /> )}

        {ideas.map( idea => (
          <div className="tile wide idea" key={idea.key}>
            <Band>Recommended</Band>
            <div className="name">{idea.fromName} → {idea.name}</div>
            <div className="sub">{idea.why}</div>
            <div className="idea-actions">
              <a className="go" href={installUrl( idea.ours )}>Show me</a>
              <button type="button" onClick={() => onDismissIdea?.( idea.key )}>Not for me</button>
            </div>
            <img className="mascot" src={icon( idea.ours )} alt="" />
          </div>
        ) )}

        {/* The small tiles come before the Discover tile: they fill whatever single cells the rows
            left, and Discover always closes the bento (it used to land in the middle, 12-12). */}
        {!siteItems.length && <SiteTile items={siteItems} loading={loading} />}
        {laidOut.filter( t => t.size === 'small' ).map( entry => <PluginTile key={entry.slug} {...entry} /> )}

        {absent.length > 0 && (
          <div className={`tile more span-${moreSpan}`}>
            <Band>Discover</Band>
            <div className="name">More from Meow Apps</div>
            <div className="faces">
              {shownAbsent.map( ( { slug, plugin } ) => (
                <a key={slug} href={freeUrl( slug )} target="_blank" rel="noopener noreferrer" title={plugin.desc}>
                  <img src={plugin.icon} alt="" />
                  <span>{plugin.name.replace( /^Meow /, '' )}</span>
                </a>
              ) )}
              {hiddenAbsent > 0 && (
                <a className="more-count" href="admin.php?page=meowapps-main-menu&nekoTab=about">+{hiddenAbsent}</a>
              )}
            </div>
          </div>
        )}
      </div>
    </StyledBento>
  );
};

export { Bento, readStatus };
