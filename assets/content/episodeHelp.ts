import type { EpisodeType } from "../types/episode";

// Help texts of the "add episode" form. The episode type texts come from the old project.

export const episodeHelp = {
    episodeNumber: "The number of the episode (podcast:episode, and itunes:episode for whole numbers). It can have decimals, such as 30.1 and 30.2 for the parts of an episode. The form suggests the number after the existing episodes. Serial podcasts need it.",
    seasonNumber: "The season of the episode (itunes:season and podcast:season). Leave it empty when the show has no seasons. Episodes are listed by season, then by episode number.",
    seasonName: "The title of the season, such as \"The Hound\" (the name of podcast:season).",
    guests:
        "The people who take part in this episode besides the team of the podcast, such as a guest (podcast:person of the episode). Each has a group and a role in this episode. " +
        "An episode with guests lists the team of the podcast and the guests.",
    explicit: "Yes shows an Explicit parental advisory for this episode in Apple Podcasts.",
    description: "Plain text that describes the episode (the description tag). Apple Podcasts accepts up to 4000 bytes.",
    content: "Like the description, but with HTML, for example links or paragraphs (content:encoded).",
    publishedAt: "The publication date of the episode (pubDate). It does not schedule anything.",
    author: "The author of this episode (itunes:author). The form fills in the author of the podcast.",
    upload: "The cover can be uploaded on the edit page of the episode, below this form. The audio file follows later; until then, a new episode is saved as a draft.",
};

export const episodeTypeDescriptions: Record<EpisodeType, { label: string; text: string }> = {
    full: {
        label: "Full (default)",
        text: "Choose Full when publishing regular content for your show. Full episodes have an episode number and are the most common type of episode.",
    },
    trailer: {
        label: "Trailer (teaser)",
        text:
            "Choose Trailer when publishing a short, promotional piece of content that represents a preview of your show. " +
            "Trailer episodes are listed at the beginning of your episodes and do not have an episode number. " +
            "Publishing a trailer is a good way to generate interest in a new show.",
    },
    bonus: {
        label: "Bonus (extra content)",
        text:
            "Choose Bonus when publishing extra content for your show, such as behind-the-scenes content, corrections or shout-outs. " +
            "Bonus episodes do not have an episode number and are presented in order of the publishing date.",
    },
};
