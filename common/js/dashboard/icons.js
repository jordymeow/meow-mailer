// The few icons NekoUI doesn't have, drawn like its Lucide ones (24 grid, 2px round strokes) and
// usable anywhere a NekoIcon name is: NekoButton's icon prop, or as a component.
import React from 'react';

const HeartIcon = ( { size = 18, strokeWidth = 2, ...rest } ) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={strokeWidth}
    strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...rest}>
    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
  </svg>
);

export { HeartIcon };
