// The Errors tab: this week at a glance (all clear, or which plugin and how bad), then the full PHP
// error log. White cards, not tiles: it's a page to read, not to glance at.

import React, { useMemo } from 'react';
import Styled from 'styled-components';
import { NekoIcon } from '@neko-ui';
import { PLUGINS } from './plugins';
import { card, MUTED, RED } from './ui';
import { problemsByOwner } from './facts';
import { ErrorLogs } from './Raw';

const StyledErrorsTab = Styled.div`
  display: flex;
  flex-direction: column;
  gap: 16px;
  width: 100%;

  .box { ${card} border-radius: 18px; padding: 18px 20px; }
  .box-title { display: flex; align-items: baseline; gap: 10px; margin: 0 0 14px; font-size: 15px; font-weight: 700; color: var(--neko-font-color); }
  .box-title span { font-size: 12.5px; font-weight: 400; color: ${MUTED}; }

  /* This week: all clear in one big friendly line, or one small card per source. */
  .clear { display: flex; align-items: center; gap: 16px; }
  .clear-mark {
    display: grid;
    place-items: center;
    width: 52px;
    height: 52px;
    border-radius: 50%;
    color: #fff;
    background: linear-gradient(140deg, #34b872, #1c8a57);
    flex: none;
    &.failed { background: linear-gradient(140deg, #f2a640, #d4721a); }
  }
  .clear b { display: block; font-size: 18px; color: var(--neko-font-color); }
  .clear span { font-size: 13px; color: ${MUTED}; }

  .sources { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; }
  .source {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 14px;
    background: #f6f7fb;
    img, .glyph { width: 40px; height: 40px; border-radius: 10px; flex: none; }
    .glyph { display: grid; place-items: center; background: #e9ecf3; color: ${MUTED}; }
    b { display: block; font-size: 14px; color: var(--neko-font-color); }
    &.bad { background: #fdeeee; }
  }
  .counts { display: flex; gap: 6px; margin-top: 4px; flex-wrap: wrap; }
  .count { padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 700; }
  .count.fatal { background: #fbd9d9; color: ${RED}; }
  .count.other { background: #fde9cc; color: #b9660f; }
`;

const Errors = ( { problems, entries, failed, unreadable } ) => {
  const sources = useMemo( () => problemsByOwner( problems || [] ), [problems] );
  const loading = problems === undefined;

  return (
    <StyledErrorsTab>
      <div className="box">
        <div className="box-title">This week
          {!loading && sources.length > 0 && <span>{problems.length} distinct {problems.length === 1 ? 'problem' : 'problems'}</span>}
        </div>
        {loading && <span className="row-note">Reading the log…</span>}
        {!loading && sources.length === 0 && (
          // A log that couldn't be read (request failed, or the host keeps it out of WordPress's reach)
          // must never look like a clean week.
          <div className="clear">
            <span className={`clear-mark${failed || unreadable ? ' failed' : ''}`}>
              <NekoIcon raw icon={failed || unreadable ? 'warning' : 'check'} width={24} height={24} />
            </span>
            <div>
              <b>{failed ? 'The log could not be read from here'
                : unreadable ? 'WordPress can\'t read your PHP error log' : 'No PHP errors this week'}</b>
              <span>{failed || unreadable ? 'Your host keeps it elsewhere: your hosting control panel shows it.'
                : 'Nothing went wrong in the last 7 days.'}</span>
            </div>
          </div>
        )}
        {sources.length > 0 && (
          <div className="sources">
            {sources.map( source => {
              const plugin = PLUGINS[( source.owner || '' ).replace( /-pro$/, '' )];
              return (
                <div className={`source${source.fatal ? ' bad' : ''}`} key={source.name}>
                  {plugin
                    ? <img src={plugin.icon} alt="" />
                    : <span className="glyph"><NekoIcon raw icon={source.owner === 'WordPress' ? 'home' : 'plug'} width={20} height={20} /></span>}
                  <div>
                    <b>{source.name}</b>
                    <div className="counts">
                      {source.fatal > 0 && <span className="count fatal">{source.fatal} fatal</span>}
                      {source.other > 0 && <span className="count other">{source.other} {source.other === 1 ? 'warning' : 'warnings'}</span>}
                    </div>
                  </div>
                </div>
              );
            } )}
          </div>
        )}
      </div>

      <div className="box">
        <div className="box-title">The full log</div>
        {entries === undefined && !failed
          ? <span className="row-note">Reading the log…</span>
          : <ErrorLogs entries={entries} failed={failed} />}
      </div>
    </StyledErrorsTab>
  );
};

export { Errors };
