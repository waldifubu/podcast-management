<?php

namespace App\Enum;

/**
 * Apple Podcasts categories. The value is the text of the itunes:category tag.
 * See https://podcasters.apple.com/support/1691-apple-podcasts-categories.
 */
enum Category: string
{
    case Arts = 'Arts';
    case Books = 'Books';
    case Design = 'Design';
    case FashionAndBeauty = 'Fashion & Beauty';
    case Food = 'Food';
    case PerformingArts = 'Performing Arts';
    case VisualArts = 'Visual Arts';

    case Business = 'Business';
    case Careers = 'Careers';
    case Entrepreneurship = 'Entrepreneurship';
    case Investing = 'Investing';
    case Management = 'Management';
    case Marketing = 'Marketing';
    case NonProfit = 'Non-Profit';

    case Comedy = 'Comedy';
    case ComedyInterviews = 'Comedy Interviews';
    case Improv = 'Improv';
    case StandUp = 'Stand-Up';

    case Education = 'Education';
    case Courses = 'Courses';
    case HowTo = 'How To';
    case LanguageLearning = 'Language Learning';
    case SelfImprovement = 'Self-Improvement';

    case Fiction = 'Fiction';
    case ComedyFiction = 'Comedy Fiction';
    case Drama = 'Drama';
    case ScienceFiction = 'Science Fiction';

    case Government = 'Government';

    case History = 'History';

    case HealthAndFitness = 'Health & Fitness';
    case AlternativeHealth = 'Alternative Health';
    case Fitness = 'Fitness';
    case Medicine = 'Medicine';
    case MentalHealth = 'Mental Health';
    case Nutrition = 'Nutrition';
    case Sexuality = 'Sexuality';

    case KidsAndFamily = 'Kids & Family';
    case EducationForKids = 'Education for Kids';
    case Parenting = 'Parenting';
    case PetsAndAnimals = 'Pets & Animals';
    case StoriesForKids = 'Stories for Kids';

    case Leisure = 'Leisure';
    case AnimationAndManga = 'Animation & Manga';
    case Automotive = 'Automotive';
    case Aviation = 'Aviation';
    case Crafts = 'Crafts';
    case Games = 'Games';
    case Hobbies = 'Hobbies';
    case HomeAndGarden = 'Home & Garden';
    case VideoGames = 'Video Games';

    case Music = 'Music';
    case MusicCommentary = 'Music Commentary';
    case MusicHistory = 'Music History';
    case MusicInterviews = 'Music Interviews';

    case News = 'News';
    case BusinessNews = 'Business News';
    case DailyNews = 'Daily News';
    case EntertainmentNews = 'Entertainment News';
    case NewsCommentary = 'News Commentary';
    case Politics = 'Politics';
    case SportsNews = 'Sports News';
    case TechNews = 'Tech News';

    case ReligionAndSpirituality = 'Religion & Spirituality';
    case Buddhism = 'Buddhism';
    case Christianity = 'Christianity';
    case Hinduism = 'Hinduism';
    case Islam = 'Islam';
    case Judaism = 'Judaism';
    case Religion = 'Religion';
    case Spirituality = 'Spirituality';

    case Science = 'Science';
    case Astronomy = 'Astronomy';
    case Chemistry = 'Chemistry';
    case EarthSciences = 'Earth Sciences';
    case LifeSciences = 'Life Sciences';
    case Mathematics = 'Mathematics';
    case NaturalSciences = 'Natural Sciences';
    case Nature = 'Nature';
    case Physics = 'Physics';
    case SocialSciences = 'Social Sciences';

    case SocietyAndCulture = 'Society & Culture';
    case Documentary = 'Documentary';
    case PersonalJournals = 'Personal Journals';
    case Philosophy = 'Philosophy';
    case PlacesAndTravel = 'Places & Travel';
    case Relationships = 'Relationships';

    case Sports = 'Sports';
    case Baseball = 'Baseball';
    case Basketball = 'Basketball';
    case Cricket = 'Cricket';
    case FantasySports = 'Fantasy Sports';
    case Football = 'Football';
    case Golf = 'Golf';
    case Hockey = 'Hockey';
    case Rugby = 'Rugby';
    case Running = 'Running';
    case Soccer = 'Soccer';
    case Swimming = 'Swimming';
    case Tennis = 'Tennis';
    case Volleyball = 'Volleyball';
    case Wilderness = 'Wilderness';
    case Wrestling = 'Wrestling';

    case Technology = 'Technology';

    case TrueCrime = 'True Crime';

    case TvAndFilm = 'TV & Film';
    case AfterShows = 'After Shows';
    case FilmHistory = 'Film History';
    case FilmInterviews = 'Film Interviews';
    case FilmReviews = 'Film Reviews';
    case TvReviews = 'TV Reviews';

    /**
     * Returns the top-level category of a subcategory, or null for a top-level category.
     */
    public function parent(): ?self
    {
        return match ($this) {
            self::Books,
            self::Design,
            self::FashionAndBeauty,
            self::Food,
            self::PerformingArts,
            self::VisualArts,
            => self::Arts,
            self::Careers,
            self::Entrepreneurship,
            self::Investing,
            self::Management,
            self::Marketing,
            self::NonProfit,
            => self::Business,
            self::ComedyInterviews,
            self::Improv,
            self::StandUp,
            => self::Comedy,
            self::Courses,
            self::HowTo,
            self::LanguageLearning,
            self::SelfImprovement,
            => self::Education,
            self::ComedyFiction,
            self::Drama,
            self::ScienceFiction,
            => self::Fiction,
            self::AlternativeHealth,
            self::Fitness,
            self::Medicine,
            self::MentalHealth,
            self::Nutrition,
            self::Sexuality,
            => self::HealthAndFitness,
            self::EducationForKids,
            self::Parenting,
            self::PetsAndAnimals,
            self::StoriesForKids,
            => self::KidsAndFamily,
            self::AnimationAndManga,
            self::Automotive,
            self::Aviation,
            self::Crafts,
            self::Games,
            self::Hobbies,
            self::HomeAndGarden,
            self::VideoGames,
            => self::Leisure,
            self::MusicCommentary,
            self::MusicHistory,
            self::MusicInterviews,
            => self::Music,
            self::BusinessNews,
            self::DailyNews,
            self::EntertainmentNews,
            self::NewsCommentary,
            self::Politics,
            self::SportsNews,
            self::TechNews,
            => self::News,
            self::Buddhism,
            self::Christianity,
            self::Hinduism,
            self::Islam,
            self::Judaism,
            self::Religion,
            self::Spirituality,
            => self::ReligionAndSpirituality,
            self::Astronomy,
            self::Chemistry,
            self::EarthSciences,
            self::LifeSciences,
            self::Mathematics,
            self::NaturalSciences,
            self::Nature,
            self::Physics,
            self::SocialSciences,
            => self::Science,
            self::Documentary,
            self::PersonalJournals,
            self::Philosophy,
            self::PlacesAndTravel,
            self::Relationships,
            => self::SocietyAndCulture,
            self::Baseball,
            self::Basketball,
            self::Cricket,
            self::FantasySports,
            self::Football,
            self::Golf,
            self::Hockey,
            self::Rugby,
            self::Running,
            self::Soccer,
            self::Swimming,
            self::Tennis,
            self::Volleyball,
            self::Wilderness,
            self::Wrestling,
            => self::Sports,
            self::AfterShows,
            self::FilmHistory,
            self::FilmInterviews,
            self::FilmReviews,
            self::TvReviews,
            => self::TvAndFilm,
            default => null,
        };
    }

    public function isSubcategory(): bool
    {
        return null !== $this->parent();
    }

    /**
     * @return list<self>
     */
    public function subcategories(): array
    {
        return array_values(array_filter(self::cases(), fn (self $category): bool => $category->parent() === $this));
    }
}
