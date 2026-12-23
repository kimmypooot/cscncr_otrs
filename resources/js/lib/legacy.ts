/**
 * A picture, video or file still served by the legacy site at the domain root,
 * so replacing it there updates it here. Copy the files into this app before
 * the legacy site is retired.
 */
export const legacyAsset = (path: string) => `/${path}`;
