export interface ParticipantBell {
    unread: number;
    /** Newest first. */
    items: {
        id: number;
        title: string;
        training: string;
        text: string;
        page: 'trainings' | 'certificates';
        unread: boolean;
        when: string;
    }[];
}
