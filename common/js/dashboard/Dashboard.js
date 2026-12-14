// The Meow Apps dashboard, shared by every Meow plugin. Five sections, picked from buttons in the header,
// one look (white cards): Meow Apps (verdict, to-dos, plugin cards), Health (the site in plain words),
// Errors (the PHP log), Settings (shared preferences) and About. Loads its data once here and hands it down.

const { useState, useEffect, useMemo, useCallback } = wp.element;
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';

import { NekoPage, NekoHeader, NekoWrapper, NekoBlock, NekoButton,
  NekoColumn, NekoSettings, NekoCheckboxGroup, NekoCheckbox, NekoMessage, nekoFetch } from '@neko-ui';

import { apiUrl, restUrl, pluginUrl, restNonce } from '@app/settings';
import { StyledSettingAction, StyledDashboardBody, StyledDashboardHeader } from './Dashboard.styled';
import { readSite, recentProblems } from './facts';
import { Home } from './Home';
import { HeartIcon } from './icons';
import { Health } from './Health';
import { Errors } from './Errors';
import { About } from './About';

if ( !apiUrl || !restUrl || !pluginUrl ) {
  console.error( '[@common/dashboard] apiUrl, restUrl and pluginUrl are mandatory.' );
}

const CommonApiUrl = `${restUrl}/meow-common/v1`;

// The sections are buttons in the header, not a tab bar under it (Jordy, 12-12). The keys stay the old
// tab keys, so every link with &nekoTab=health (and the like) still opens the right one.
// Settings and About are icon only (Jordy): they are rarely opened, and the name shows on hover.

const SECTIONS = [
  { key: 'meow-apps', label: 'Home', icon: 'home' },
  { key: 'health', label: 'Health', icon: HeartIcon },
  { key: 'errors', label: 'Errors', icon: 'debug' },
  { key: 'settings', label: 'Settings', icon: 'cog', iconOnly: true },
  { key: 'about', label: 'About', icon: 'info-outline', iconOnly: true },
];

const readSection = () => {
  try {
    const key = new URL( window.location.href ).searchParams.get( 'nekoTab' );
    return SECTIONS.some( s => s.key === key ) ? key : 'meow-apps';
  }
  catch {
    return 'meow-apps';
  }
};

const keepSectionInUrl = ( key ) => {
  try {
    const url = new URL( window.location.href );
    url.searchParams.set( 'nekoTab', key );
    window.history.replaceState( null, '', url.toString() );
  }
  catch { /* the section still changes, only the URL doesn't */ }
};
const post = ( path, json ) => nekoFetch( `${CommonApiUrl}/${path}`, { method: 'POST', nonce: restNonce, ...( json && { json } ) } );

const Dashboard = () => {
  const queryClient = useQueryClient();
  const [fatalError, setFatalError] = useState( false );
  const [phpInfo, setPhpInfo] = useState( '' );
  const site = useMemo( readSite, [] );
  const [section, setSection] = useState( readSection );
  const openSection = ( key ) => {
    setSection( key );
    keepSectionInUrl( key );
  };

  const { data: settings, error: queryError } = useQuery( {
    queryKey: ['all_settings'],
    queryFn: () => post( 'all_settings/' ).then( r => r.data ),
  } );

  const { data: installedPlugins } = useQuery( {
    queryKey: ['installed_plugins'],
    queryFn: () => post( 'installed_plugins/' ).then( r => r.data || {} ),
    staleTime: 60 * 1000,
  } );

  // An older copy of the routes elsewhere answers 404 here: then no idea is hidden, which is harmless.
  const { data: dismissedIdeas } = useQuery( {
    queryKey: ['ideas_dismissed'],
    queryFn: () => post( 'ideas_dismissed/' ).then( r => r.data || [] ).catch( () => [] ),
    staleTime: 60 * 1000,
  } );
  const { data: speedHistory } = useQuery( {
    queryKey: ['speed_history'],
    queryFn: () => post( 'speed_history/' ).then( r => r.data || [] ).catch( () => [] ),
    staleTime: 5 * 60 * 1000,
  } );
  const saveSpeed = useCallback( ( results ) => {
    post( 'speed_save/', { results } )
      .then( r => r?.success && queryClient.setQueryData( ['speed_history'], r.data ) )
      .catch( () => { /* an older copy of the routes: the result just isn't kept */ } );
  }, [queryClient] );
  const dismissIdeaMutation = useMutation( {
    mutationFn: ( key ) => post( 'ideas_dismiss/', { key } ),
    onMutate: ( key ) => queryClient.setQueryData( ['ideas_dismissed'], ( old ) => [...( old || [] ), key] ),
    onSettled: () => queryClient.invalidateQueries( ['ideas_dismissed'] ),
  } );

  // Read once on arrival: the verdict on Home and the Errors rating both depend on it.
  const { data: logData, isError: logFailed } = useQuery( {
    queryKey: ['error_logs'],
    // An older copy of the route sends no "readable": treat it as readable, like before.
    queryFn: () => post( 'error_logs' ).then( r => ( { entries: ( r.data || [] ).reverse(), readable: r.readable !== false } ) ),
    staleTime: 5 * 60 * 1000,
    retry: false,
  } );
  const logEntries = logData?.entries;
  const logUnreadable = logData ? !logData.readable : false;
  const problems = useMemo( () => ( logEntries ? recentProblems( logEntries ) : ( logFailed ? [] : undefined ) ),
    [logEntries, logFailed] );

  const { data: analysisStatus, refetch: refetchAnalysis } = useQuery( {
    queryKey: ['analysis_status'],
    queryFn: () => post( 'analysis_status/' ).then( r => r.data ),
    staleTime: 5 * 60 * 1000,
  } );

  const updateOptionMutation = useMutation( {
    mutationFn: ( { value, id } ) => post( 'update_option', { name: id, value } ),
    onSuccess: () => queryClient.invalidateQueries( ['all_settings'] ),
  } );

  useEffect( () => {
    if ( queryError && !fatalError ) {
      setFatalError( true );
      console.error( 'Error from useQuery', queryError.message );
    }
  }, [queryError] );

  useEffect( () => {
    const info = document.getElementById( 'meow-common-phpinfo' );
    if ( info ) {
      setPhpInfo( info.innerHTML );
    }
  }, [] );

  const [forgetting, setForgetting] = useState( false );
  const forgetAnalysis = useCallback( async () => {
    setForgetting( true );
    try {
      await post( 'analysis_forget/' );
      await refetchAnalysis();
    }
    finally {
      setForgetting( false );
    }
  }, [refetchAnalysis] );

  const handleUpdateOption = ( value, id ) => updateOptionMutation.mutate( { value, id } );
  const dismissIdea = ( key ) => dismissIdeaMutation.mutate( key );
  const hideMeowApps = settings?.meowapps_hide_meowapps;
  const forceSslVerify = settings?.force_sslverify;

  return (
    <NekoPage showRestError={fatalError}>
      <StyledDashboardHeader>
        <NekoHeader title="The Dashboard">
          {SECTIONS.map( ( { key, label, icon, iconOnly } ) => (
            iconOnly
              // No children at all, or NekoButton keeps an empty label area next to the icon.
              ? <NekoButton key={key} className={section === key ? 'header active' : 'header'} icon={icon}
                title={label} onClick={() => openSection( key )} />
              : <NekoButton key={key} className={section === key ? 'header active' : 'header'} icon={icon}
                onClick={() => openSection( key )}>{label}</NekoButton>
          ) )}
        </NekoHeader>
      </StyledDashboardHeader>
      <NekoWrapper>
        <NekoColumn full>
          <StyledDashboardBody>
            {section === 'meow-apps' && <>
              <Home installedPlugins={installedPlugins} site={site} problems={problems}
                dismissedIdeas={dismissedIdeas} onDismissIdea={dismissIdea} />
            </>}
            {section === 'health' && <>
              <Health site={site} problems={problems} phpInfo={phpInfo} logUnreadable={logUnreadable}
                speedHistory={speedHistory} onSpeedDone={saveSpeed}
                analysisStatus={analysisStatus} onAnalysisDone={refetchAnalysis} />
            </>}
            {section === 'errors' && <>
              <Errors problems={problems} entries={logEntries} failed={logFailed} unreadable={logUnreadable} />
            </>}
            {section === 'settings' && <>
              <NekoBlock title="Shared Preferences"
                subtitle="Settings every Meow Apps plugin on this site shares, and the data the dashboard keeps about it.">
                {hideMeowApps && (
                  <NekoMessage variant="warning">
                    The Meow Apps menu is hidden right now, so every plugin screen behind it is only reachable by direct link.
                  </NekoMessage>
                )}
                {/* The AI review keeps its answer so it survives a reload; someone has to be able to remove it. */}
                {( analysisStatus?.last || analysisStatus?.consented ) && (
                  <NekoSettings title="Site analysis">
                    <StyledSettingAction>
                      <NekoButton className="danger" onClick={forgetAnalysis} disabled={forgetting} isBusy={forgetting}>
                        Forget the stored analysis
                      </NekoButton>
                      <span className="action-note">
                        Removes the saved answer and this site's agreement to send data for it.
                        {analysisStatus?.last?.ranAt && ` Last run ${analysisStatus.last.ranAt}.`}
                      </span>
                    </StyledSettingAction>
                  </NekoSettings>
                )}
                <NekoSettings title="Main Menu">
                  <NekoCheckboxGroup max="1">
                    <NekoCheckbox name="meowapps_hide_meowapps" variant="danger"
                      label="Hide the Meow Apps menu (not recommended)"
                      description={'Removes the Meow Apps menu on the left, and every plugin screen inside it. '
                        + 'To bring it back, tick "Show Meow Apps Menu" in Settings → General.'}
                      value="1" disabled={updateOptionMutation.isPending}
                      checked={hideMeowApps} onChange={handleUpdateOption} />
                  </NekoCheckboxGroup>
                </NekoSettings>
                <NekoSettings title="SSL Verify">
                  <NekoCheckboxGroup max="1">
                    <NekoCheckbox name="force_sslverify" variant="danger"
                      label="Force SSL verification (not recommended)"
                      description={'Requires a valid SSL certificate when checking a licence or fetching an update. '
                        + 'Hosts with an out-of-date certificate bundle will fail both, which is why it is off by default.'}
                      value="1" disabled={updateOptionMutation.isPending}
                      checked={forceSslVerify} onChange={handleUpdateOption} />
                  </NekoCheckboxGroup>
                </NekoSettings>
              </NekoBlock>
            </>}
            {section === 'about' && <>
              <About />
            </>}
          </StyledDashboardBody>
        </NekoColumn>
      </NekoWrapper>
    </NekoPage>
  );
};

export { Dashboard };
