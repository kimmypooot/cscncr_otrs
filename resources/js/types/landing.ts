export type LinkIcon = 'receipt' | 'calendar' | 'file' | 'form';

/** The words and photos HRD can change on the landing page. */
export interface LandingContent {
    hero: { welcome: string; title: string; text: string; photo: string };
    steps: {
        heading: string;
        text: string;
        items: { title: string; text: string }[];
        video_heading: string;
        video_text: string;
    };
    links: {
        heading: string;
        items: { icon: LinkIcon; title: string; text: string; url: string }[];
    };
    announcements: {
        heading: string;
        text: string;
        photos: { src: string; alt: string }[];
    };
    about: {
        heading: string;
        text: string;
        /** One on each line. */
        points: string;
        photo: string;
        alt: string;
    };
}
