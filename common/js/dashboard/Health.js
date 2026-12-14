// The Health tab, as a bento like Home (Jordy, 12-12): three coloured ratings, the server and
// WordPress in plain words, then a speed test, the support report and AI Engine's opinion as tiles,
// and every PHP setting folded at the very bottom.

import React, { useState, useMemo, useCallback } from 'react';
import Styled from 'styled-components';
import { NekoIcon, nekoFetch } from '@neko-ui';
import { restUrl, restNonce } from '@app/settings';
import { readStatus } from './Bento';
import { MUTED, GREEN, GREY, ORANGE, RED, tileKit, tileColors } from './ui';
import { freeUrl, icon } from './plugins';
import { siteChecks, healthRatings, shortenPaths, buildReport, PROBLEM_WORDS } from './facts';
import { PhpInfo } from './Raw';

const CommonApiUrl = `${restUrl}/meow-common/v1`;
const TONE_ICONS = { good: 'check-circle', warning: 'warning', bad: 'alert-circle', neutral: 'info-outline' };
const AREA_ICONS = { Speed: 'zap', Environment: 'server', Errors: 'alert-triangle' };
const SEVERITY_TONE = { high: 'bad', medium: 'warning', low: 'neutral' };
// One icon per fact, coloured by its state; the explanation lives in the tooltip. Only a problem
// keeps a few words on screen (PROBLEM_WORDS; Jordy: less text, more icons).
const FACT_ICONS = {
  php: 'terminal', memory: 'brain', time: 'timer-outline', upload: 'upload', vars: 'list-checks',
  database: 'database', webserver: 'server', wordpress: 'dashboard', theme: 'image', plugins: 'plug',
  https: 'lock', cron: 'sync', debug: 'debug', cache: 'zap',
};
const ratingTone = r => !r ? 'none' : ( r >= 4 ? 'good' : ( r >= 3 ? 'warning' : 'bad' ) );

const SPEED_TESTS = [
  { request: 'empty_request', label: 'Server', icon: 'server', note: 'How fast WordPress answers an empty request.' },
  { request: 'file_operation', label: 'Disk', icon: 'save', note: 'Writes and deletes a 10 MB file.' },
  { request: 'sql_request', label: 'Database', icon: 'database', note: 'Counts every post in the database.' },
];
const SAMPLES = 5;

const StyledHealthTab = Styled.div`
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 14px;
  width: 100%;

  ${tileKit}

  .span-2 { grid-column: span 2; }
  .span-3 { grid-column: span 3; }
  .span-6 { grid-column: span 6; }
  @media (max-width: 1000px) {
    grid-template-columns: 1fr;
    .span-2, .span-3, .span-6 { grid-column: span 1; }
  }

  .rating { min-height: 132px; }
  .dots { display: flex; gap: 5px; margin-top: 6px; }
  .dots i { width: 9px; height: 9px; border-radius: 50%; background: rgba(255, 255, 255, 0.3); }
  .dots i.on { background: #fff; }

  /* The facts, two per line, each with its icon in its state colour. A problem gets tinted. */
  .facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-top: 12px; }
  .fact {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
    padding: 8px 10px;
    border-radius: 12px;
    background: #f6f7fb;
    font-size: 13px;

    svg { flex: none; }
    .label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .value { font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; max-width: 50%; overflow: hidden; text-overflow: ellipsis; }
    &.warning { background: #fff3e2; .value, .problem { color: ${ORANGE}; } }
    &.bad { background: #fdeaea; .value, .problem { color: ${RED}; } }
    .problem { font-weight: 600; }
  }
  .tone-good { color: ${GREEN}; } .tone-warning { color: ${ORANGE}; } .tone-bad { color: ${RED}; } .tone-neutral { color: ${GREY}; }
  .facts-empty { margin-top: 12px; font-size: 13px; color: ${MUTED}; }

  /* Speed: three numbers side by side. */
  .stats { display: flex; gap: 18px; margin-top: auto; padding-top: 14px; }
  .stat b { display: block; font-size: 26px; font-weight: 800; letter-spacing: -0.02em; line-height: 1; font-variant-numeric: tabular-nums; }
  .stat b small { font-size: 12px; font-weight: 600; opacity: 0.8; margin-left: 2px; }
  .stat span { font-size: 12px; opacity: 0.85; }
  .stat.pending b { opacity: 0.45; }
  .tile-actions { display: flex; align-items: center; gap: 14px; margin-top: auto; padding-top: 14px; flex-wrap: wrap; }
  .tile-actions .go { margin-top: 0; }
  .tile-actions a.plain { color: #fff; font-weight: 700; font-size: 12.5px; text-decoration: none; }
  .tile-actions a.plain:hover { text-decoration: underline; }
  .note { font-size: 12.5px; opacity: 0.9; }

  .findings { display: flex; flex-direction: column; gap: 6px; margin-top: 10px; max-width: 80%; }
  .finding {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 7px 11px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.16);
    font-size: 13px;
    svg { flex: none; }
  }

  .fold {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    padding: 0;
    border: 0;
    background: none;
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    color: var(--neko-font-color);
    cursor: pointer;
    &:hover { color: var(--neko-main-color); }
  }
  .fold-body { margin-top: 14px; }
`;

const Ratings = ( { ratings } ) => ratings.map( r => {
  const tone = ratingTone( r.rating );
  return (
    <div key={r.area} className="tile rating span-2" title={r.summary} style={tileColors( tone )}>
      <div className="name">{r.area}</div>
      <span className="dots">{[1, 2, 3, 4, 5].map( n => <i key={n} className={n <= r.rating ? 'on' : ''} /> )}</span>
      <div className="word">{r.label}</div>
      <span className="deco"><NekoIcon raw icon={AREA_ICONS[r.area]} width={120} height={120} /></span>
    </div>
  );
} );

const FactList = ( { title, checks } ) => (
  <div className="tile white span-3">
    <div className="name">{title}</div>
    {checks.length === 0 && <div className="facts-empty">Update your Meow plugins to see this here.</div>}
    <div className="facts">
      {checks.map( check => {
        const problem = check.tone === 'warning' || check.tone === 'bad';
        const word = problem && ( check.word || PROBLEM_WORDS[check.key] );
        return (
          <div className={`fact ${problem ? check.tone : ''}`} key={check.key} title={check.note || undefined}>
            <NekoIcon raw icon={FACT_ICONS[check.key] || 'info-outline'} width={17} height={17} className={`tone-${check.tone}`} />
            <span className="label">{check.label}{word && <span className="problem"> {word}</span>}</span>
            <span className="value">{check.value}</span>
          </div>
        );
      } )}
    </div>
  </div>
);

// The saved runs (newest last), and how the latest compares with the one before: the three tests
// added up, so one line says it all.
const day = at => new Date( at * 1000 ).toLocaleDateString( undefined, { month: 'short', day: 'numeric' } );
const total = run => SPEED_TESTS.reduce( ( n, t ) => n + ( Number( run?.results?.[t.request] ) || 0 ), 0 );

const SpeedTrend = ( { history } ) => {
  if ( !history?.length ) return null;
  const last = history[history.length - 1];
  const before = history.length > 1 ? history[history.length - 2] : null;
  let trend = '';
  if ( before && total( before ) ) {
    const change = Math.round( ( total( last ) - total( before ) ) / total( before ) * 100 );
    const when = day( before.at ) === day( last.at ) ? 'the previous run' : day( before.at );
    trend = Math.abs( change ) < 5 ? ` · about the same as ${when}`
      : ` · ${Math.abs( change )}% ${change < 0 ? 'faster' : 'slower'} than ${when}`;
  }
  return <div className="note" title={`${history.length} ${history.length === 1 ? 'run' : 'runs'} saved`}>Last run {day( last.at )}{trend}</div>;
};

const savedResults = ( history ) => {
  const last = history?.[history.length - 1];
  return last ? SPEED_TESTS.map( t => ( { ...t, ms: Number( last.results?.[t.request] ) } ) ).filter( t => t.ms >= 0 ) : [];
};

// A few quick samples per test, one test after the other: enough for a fair average without
// putting load on a live site. The slowest test decides the Speed rating.
const SpeedTest = ( { results, onResults, onDone, history } ) => {
  const [running, setRunning] = useState( false );
  const [failed, setFailed] = useState( false );

  const run = useCallback( async () => {
    setRunning( true );
    setFailed( false );
    const done = [];
    try {
      for ( const test of SPEED_TESTS ) {
        const times = [];
        for ( let i = 0; i < SAMPLES; i++ ) {
          const started = performance.now();
          await nekoFetch( `${CommonApiUrl}/${test.request}`, { method: 'POST', nonce: restNonce } );
          times.push( performance.now() - started );
          await new Promise( r => setTimeout( r, 250 ) );
        }
        done.push( { ...test, ms: Math.round( times.reduce( ( a, b ) => a + b, 0 ) / times.length ) } );
        onResults( [...done] );
      }
      onDone && onDone( Object.fromEntries( done.map( d => [d.request, d.ms] ) ) );
    }
    catch ( e ) {
      setFailed( true );
    }
    finally {
      setRunning( false );
    }
  }, [onResults, onDone] );

  // The three tests are always shown, faded until they have run, so the tile shows what it will
  // measure instead of a paragraph about it.
  const byRequest = Object.fromEntries( results.map( r => [r.request, r] ) );
  return (
    <div className="tile span-2" style={tileColors( 'night' )}>
      <div className="name">Speed test</div>
      <div className="stats">
        {SPEED_TESTS.map( test => {
          const r = byRequest[test.request];
          return (
            <div className={`stat${r ? '' : ' pending'}`} key={test.request} title={test.note}>
              <b>{r ? <>{r.ms}<small>ms</small></> : ( running ? '…' : '·' )}</b>
              <span>{test.label}</span>
            </div>
          );
        } )}
      </div>
      {!running && <SpeedTrend history={history} />}
      {failed && <div className="note" title="A security plugin blocking the REST API is the usual cause.">The test could not reach your site.</div>}
      <div className="tile-actions">
        <button type="button" className="go" onClick={run} disabled={running}>
          {running ? 'Testing…' : ( results.length ? 'Run again' : 'Run the test' )}
        </button>
      </div>
      <span className="deco"><NekoIcon raw icon="zap" width={120} height={120} /></span>
    </div>
  );
};

// What AI Engine is asked: the facts on this page, with file paths shortened before they leave.
const analysisFacts = ( checks, problems, rows, speed ) => ( {
  php: Object.fromEntries( checks.map( c => [c.label, c.value] ) ),
  speed: speed.map( s => ( { test: s.label, averageMs: s.ms, samples: SAMPLES } ) ),
  errors: {
    distinctProblems: problems.length,
    totalEntries: problems.reduce( ( n, p ) => n + p.count, 0 ),
    top: problems.slice( 0, 12 ).map( p => ( { type: p.type, from: p.owner, times: p.count, message: shortenPaths( p.content ).slice( 0, 220 ) } ) ),
  },
  meowPluginsInstalled: rows.map( r => `${r.slug} (active)` ),
} );

const AiReview = ( { status, facts, onDone } ) => {
  const [busy, setBusy] = useState( false );
  const [error, setError] = useState( null );
  const [verdict, setVerdict] = useState( null );
  const shown = verdict || status?.last || null;

  const run = async () => {
    setBusy( true );
    setError( null );
    try {
      const reply = await nekoFetch( `${CommonApiUrl}/analysis_run/`, { method: 'POST', nonce: restNonce, json: { facts: facts() } } );
      if ( reply.success ) {
        setVerdict( reply.data );
        onDone && onDone();
      }
      else {
        setError( reply.message || 'AI Engine could not answer.' );
      }
    }
    catch ( e ) {
      setError( e?.message || 'AI Engine could not answer.' );
    }
    finally {
      setBusy( false );
    }
  };

  if ( !status ) return null;
  return (
    <div className="tile span-2" style={tileColors( 'ai' )} title={shown?.conclusion || undefined}>
      <div className="name">Ask AI Engine</div>
      {!status.installed && <div className="sub">It reads this page and tells you, in plain words, what is worth fixing.</div>}
      {status.installed && !status.ready && <div className="sub">AI Engine needs an API key first.</div>}
      {status.ready && !shown && <div className="sub">It reads this page and says what is worth fixing.</div>}
      {shown?.ranAt && <div className="sub">{shown.ranAt.slice( 0, 10 )}</div>}
      {( shown?.findings || [] ).length > 0 && (
        <div className="findings">
          {shown.findings.slice( 0, 4 ).map( ( f, i ) => {
            const tone = SEVERITY_TONE[f.severity] || 'neutral';
            return (
              <div className="finding" key={i} title={f.action || f.detail}>
                <NekoIcon raw icon={TONE_ICONS[tone]} width={15} height={15} />
                <span>{f.title}</span>
              </div>
            );
          } )}
        </div>
      )}
      {error && <div className="note">{error}</div>}
      <div className="tile-actions">
        {!status.installed && <a className="go" href={freeUrl( 'ai-engine' )} target="_blank" rel="noreferrer">Get AI Engine ↗</a>}
        {status.installed && !status.ready && <a className="go" href="admin.php?page=mwai_settings">Open AI Engine</a>}
        {status.ready && (
          <button type="button" className="go" onClick={run} disabled={busy}>
            {busy ? 'Reading…' : ( shown ? 'Ask again' : 'Review my site' )}
          </button>
        )}
      </div>
      <img className="mascot" src={icon( 'ai-engine' )} alt="" />
    </div>
  );
};

const Health = ( { site, problems, phpInfo, analysisStatus, onAnalysisDone, speedHistory, onSpeedDone, logUnreadable } ) => {
  const rows = useMemo( readStatus, [] );
  const checks = useMemo( () => siteChecks( site ), [site] );
  // The last saved run shows (and rates) until a new one replaces it.
  const [fresh, setFresh] = useState( null );
  const speed = fresh || savedResults( speedHistory );
  const [copied, setCopied] = useState( false );
  const [phpOpen, setPhpOpen] = useState( false );
  const ratings = useMemo( () => healthRatings( checks, problems, speed, logUnreadable ), [checks, problems, speed, logUnreadable] );

  const copyReport = async () => {
    const text = buildReport( site, rows, problems || [] );
    try {
      await navigator.clipboard.writeText( text );
    }
    catch ( e ) {
      // Non-secure origins have no clipboard API: fall back to a hidden textarea.
      const area = document.createElement( 'textarea' );
      area.value = text;
      document.body.appendChild( area );
      area.select();
      document.execCommand( 'copy' );
      area.remove();
    }
    setCopied( true );
    setTimeout( () => setCopied( false ), 2500 );
  };

  return (
    <StyledHealthTab>
      <Ratings ratings={ratings} />

      <FactList title="Server" checks={checks.filter( c => c.group === 'server' )} />
      <FactList title="WordPress" checks={checks.filter( c => c.group === 'wordpress' )} />

      <SpeedTest results={speed} onResults={setFresh} onDone={onSpeedDone} history={speedHistory} />

      <div className="tile span-2" style={tileColors( 'peach' )}>
        <div className="name">Need help?</div>
        <div className="sub" title="Versions, limits and recent errors: paste it into your message and we can help right away.">
          Copy the report, then write to us.
        </div>
        <div className="tile-actions">
          <button type="button" className="go" onClick={copyReport}>{copied ? 'Copied ✓' : 'Copy site report'}</button>
          <a className="plain" href="https://meowapps.com/contact/" target="_blank" rel="noreferrer">Contact us ↗</a>
        </div>
        <span className="deco"><NekoIcon raw icon="mail" width={120} height={120} /></span>
      </div>

      <AiReview status={analysisStatus} onDone={onAnalysisDone}
        facts={() => analysisFacts( checks, problems || [], rows, speed )} />

      <div className="tile white span-6">
        <button type="button" className="fold" aria-expanded={phpOpen} onClick={() => setPhpOpen( o => !o )}>
          All PHP settings
          <NekoIcon raw icon={phpOpen ? 'chevron-up' : 'chevron-down'} width={16} height={16} />
        </button>
        {phpOpen && <div className="fold-body"><PhpInfo html={phpInfo} /></div>}
      </div>
    </StyledHealthTab>
  );
};

export { Health };
