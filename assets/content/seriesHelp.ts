import type { FrequencyExample, RruleRuleHelp, SeriesHelpField, SeriesType } from "../types/series";

// Help texts of the "create podcast" form, taken from the old project and edited.
// A blank line starts a new paragraph in the tooltip.

export const seriesHelp: Record<SeriesHelpField, string> = {
    title:
        "It is important to have a clear, concise name for your podcast. Make your title specific. A show titled Our Community Bulletin is too vague to attract many subscribers, no matter how compelling the content.\n\n" +
        "Pay close attention to the title, because Apple Podcasts uses this field for search.\n\n" +
        "If you include a long list of keywords in an attempt to game podcast search, your show may be removed from the Apple directory.",
    description:
        "One or more sentences that describe your podcast to potential listeners. Apple Podcasts accepts up to 4000 bytes.\n\n" +
        "To include links or rich HTML in the feed, the HTML must be in a CDATA section, for example: " +
        '<![CDATA[<a href="http://www.example.com">Visit our website</a>]]>',
    author:
        "The group responsible for creating the show.\n\n" +
        "The show author most often refers to the parent company or network of a podcast, but it can also identify the host(s) if there is no company.\n\n" +
        "Author information is especially useful if a company or organization publishes multiple podcasts.",
    owner: "Contact for podcast directories (itunes:owner). Directories use the email address to verify the show. It is not shown to listeners.",
    language:
        "Because Apple Podcasts is available in territories around the world, it is critical to specify the language of a podcast. " +
        'Apple Podcasts only supports values from the ISO 639 list (two-letter language codes, with some possible modifiers, such as "fr-ca").\n\n' +
        "Invalid language codes cause your feed to fail Apple validation.",
    explicit:
        "Yes indicates explicit content. Apple Podcasts then displays an Explicit parental advisory graphic for your podcast. " +
        "Podcasts with explicit material are not available in some Apple Podcasts territories.\n\n" +
        "No indicates that your podcast does not contain explicit language or adult content. Apple Podcasts then displays a Clean parental advisory graphic.",
    complete:
        "The update status of the podcast.\n\n" +
        "Choose Yes if you will never publish another episode. The <itunes:complete> tag with the value Yes tells podcast apps that the show is complete and no more episodes will follow.",
    locked:
        "Tells other podcast hosting platforms whether they may import this feed (podcast:locked). " +
        "Yes means that any attempt to import this feed into a new platform should be rejected.",
    blocked:
        "Use this if you want your show removed from the Apple directory.\n\n" +
        "The <itunes:block> tag with the value Yes prevents the entire podcast from appearing in Apple Podcasts.",
    websiteUrl:
        "The website of the podcast (the link tag of the feed). Podcast apps show it as the home page of the show. Leave it empty to link to the page of this podcast in the application.",
    people:
        "The regular team of the show, such as the hosts (podcast:person in the channel). Each person has a group and a role in this show, and the same person can be listed with several roles. " +
        "The team is listed on every episode.",
    preferredPath:
        "The folder below the storage root that the upload forms suggest for the cover of this podcast and for the covers and radioplays of its episodes, such as night-stories/media. " +
        "Lowercase letters, digits, - and _, folders separated by /. Leave it empty to type the path at every upload. You can still change the path in the upload form.",
    ttl: "The number of minutes the feed can stay cached before podcast apps and feed readers refresh it from the source (the ttl tag of RSS 2.0).",
    frequency:
        "How often new episodes appear (podcast:updateFrequency). Podcast apps use it to show the release schedule and to decide when to check the feed.\n\n" +
        "The value is an iCalendar RRULE. Click an example below to use it.",
    publishedAt:
        "The publication date of the feed (pubDate). Leave it empty to use the time of the first publication. It does not schedule anything.",
};

export const typeDescriptions: Record<SeriesType, { summary: string; downloads: string }> = {
    episodic: {
        summary:
            "Episodic (default): episodes are meant to be consumed without any specific order. Apple Podcasts presents the newest episodes first and displays the publish date (required) of each episode. " +
            "If the show is organized into seasons, the newest season comes first. Otherwise, episodes are grouped by year published, newest first.",
        downloads: "For new subscribers, Apple Podcasts adds the newest episode to their Library.",
    },
    serial: {
        summary:
            "Serial: episodes are meant to be consumed in order. Apple Podcasts presents the oldest episodes first and displays the episode numbers (required) of each episode. " +
            "If the show is organized into seasons, the newest season comes first, and every episode needs an <itunes:episode> number.",
        downloads: "Each show type behaves differently for automatic downloads.",
    },
};

// The examples of the old project. "true" there meant "no more updates", which is the Complete switch here.
export const frequencyExamples: FrequencyExample[] = [
    { rule: "FREQ=DAILY", description: "Daily" },
    { rule: "FREQ=WEEKLY", description: "Weekly" },
    { rule: "FREQ=MONTHLY", description: "Monthly" },
    { rule: "FREQ=YEARLY", description: "Yearly" },
    { rule: "FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR", description: "Monday to Friday" },
    { rule: "FREQ=WEEKLY;BYDAY=MO,WE", description: "Monday and Wednesday" },
    { rule: "FREQ=MONTHLY;BYDAY=FR;BYMONTHDAY=13", description: "Friday the 13th" },
    { rule: "FREQ=YEARLY;BYDAY=+4TH;BYMONTH=11", description: "the fourth Thursday in November (Thanksgiving)" },
    { rule: "FREQ=WEEKLY;INTERVAL=2;BYDAY=MO;COUNT=10", description: "every other Monday for 10 weeks" },
    { rule: "FREQ=WEEKLY;UNTIL=20271231;BYDAY=MO", description: "every Monday until the end of 2027" },
    { rule: null, description: "no more updates (completed or stopped): sets Complete to Yes" },
];

/** The parts of an RRULE that the examples use. */
export const rruleParts: RruleRuleHelp[] = [
    { part: "FREQ", description: "Required. DAILY, WEEKLY, MONTHLY or YEARLY." },
    { part: "INTERVAL", description: "Every n-th period, for example INTERVAL=2 for every other week." },
    { part: "BYDAY", description: "Weekdays: MO, TU, WE, TH, FR, SA, SU. A number in front picks one of them in the month or year, for example +4TH for the fourth Thursday." },
    { part: "BYMONTHDAY", description: "Days of the month, 1 to 31." },
    { part: "BYMONTH", description: "Months, 1 to 12." },
    { part: "COUNT", description: "Ends the schedule after this many episodes." },
    { part: "UNTIL", description: "Ends the schedule on this date, written as YYYYMMDD." },
];

export const frequencyLinks = {
    tag: "https://podcasting2.org/docs/podcast-namespace/tags/update-frequency",
    rrule: "https://datatracker.ietf.org/doc/html/rfc5545#section-3.3.10",
};
