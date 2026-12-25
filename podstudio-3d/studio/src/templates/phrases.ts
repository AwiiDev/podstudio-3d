// Ready-made phrases by occasion, in the shop's language (French or English). Customers start from one
// and edit it; they are plain text, combined with any style of the gallery.

export type PhraseCategory = 'birthday' | 'family' | 'wedding' | 'love' | 'sport' | 'humour' | 'motivation' | 'party' | 'holidays' | 'team' | 'travel' | 'music' | 'gaming' | 'animals' | 'food' | 'school';

type Book = Record<PhraseCategory, string[]>;

const FR: Book = {
  birthday: ['Joyeux anniversaire', 'Born in 1990', 'Édition limitée', 'Officiellement 30 ans', 'Le roi de la fête', 'La reine de la soirée', 'Team anniversaire', '18 ans déjà !', 'Vintage depuis 1985', 'Level up : 40', 'Bon anniversaire Papa', 'Cette fille a 20 ans', 'Âge : légendaire', 'Happy Birthday'],
  family: ['Super Papa', 'Maman d’amour', 'Meilleure mamie du monde', 'Papy en or', 'Team famille', 'Mini moi', 'Grand frère officiel', 'Petite sœur adorée', 'Fils de mon père', 'La famille avant tout', 'Future maman', 'Bientôt papa', 'Tonton cool', 'Tata géniale'],
  wedding: ['Team mariée', 'Team marié', 'Just married', 'EVJF', 'EVG', 'La future mariée', 'Demoiselle d’honneur', 'Témoin officiel', 'Oui pour la vie', 'Mr & Mrs', 'Bride squad', 'Dernière nuit de liberté', 'Amoureux depuis 2015', 'Save the date'],
  love: ['Je t’aime', 'Mon cœur', 'Love', 'Toi + Moi', 'Pour toujours', 'Mon âme sœur', 'Amour infini', 'Crazy in love', 'Mon chéri', 'Ma chérie', 'Couple goals', 'Forever together', 'Tu es ma moitié', 'Love you to the moon'],
  sport: ['Team runner', 'No pain no gain', 'Champion', 'Supporter n°1', 'Allez les bleus', 'Gym addict', 'Ride or die', 'Finisher', 'Born to run', 'Coach', 'Capitaine', 'Football club', 'Basket forever', 'Victoire !'],
  humour: ['Pas du matin', 'Café d’abord', 'Expert en sieste', 'Je peux pas, j’ai pétanque', 'Mode avion', 'Chef de rien', 'Ça va, je gère', 'Bientôt le week-end', 'Pro de la procrastination', 'Ne pas déranger', 'Je suis là pour l’apéro', 'Fatigué mais stylé', 'Erreur 404 : motivation', 'Batterie faible'],
  motivation: ['Never give up', 'Crois en toi', 'Rêve grand', 'Just do it', 'Be yourself', 'Stay positive', 'Keep going', 'Rien n’est impossible', 'Good vibes only', 'Make it happen', 'Plus fort chaque jour', 'Hustle', 'Ose', 'Le meilleur reste à venir'],
  party: ['Let’s party', 'Apéro time', 'Team soirée', 'Party squad', 'Dance all night', 'On sort ce soir', 'Club des fêtards', 'Last party', 'Cheers !', 'Santé !', 'Night crew', 'Ambiance', 'Week-end mode', 'Festival vibes'],
  holidays: ['Joyeux Noël', 'Ho ho ho', 'Bonne année 2027', 'Happy Halloween', 'Trick or treat', 'Joyeuses Pâques', 'Fête des pères', 'Fête des mères', 'Saint-Valentin', 'Ramadan Moubarak', 'Aïd Moubarak', 'Pull moche de Noël', 'Lutin officiel', 'Vive les vacances'],
  team: ['Staff', 'Team building 2026', 'Équipe de choc', 'Service client', 'Bénévole', 'Organisation', 'Crew', 'Sécurité', 'Votre logo ici', 'Since 2026', 'Made in France', 'Fait main', 'Artisan', 'Nom de votre marque'],
  travel: ['Adventure awaits', 'Wanderlust', 'Road trip 2026', 'Sun, sea & sand', 'Mountain lover', 'Explore more', 'Paris', 'Marseille', 'Lyon', 'Alger', 'Casablanca', 'Tunis', 'Bon voyage', 'Vacances'],
  music: ['Music lover', 'Rock’n’roll', 'Hip-hop forever', 'Play it loud', 'DJ', 'On air', 'Live tour 2026', 'Groupie', 'Keep calm and play guitar', 'Bass face', 'Raï forever', 'Vinyl addict', 'Concert crew', 'Musique maestro'],
  gaming: ['Game over', 'Player 1', 'Level up', 'Just one more game', 'Gamer', 'Respawn', 'GG', 'Press start', 'Noob', 'Pro gamer', 'AFK', 'Victory royale', 'Loading…', 'Boss final'],
  animals: ['Dog lover', 'Cat mom', 'Mon chat est mon patron', 'Paws & love', 'Team chien', 'Team chat', 'Crazy cat lady', 'Woof', 'Miaou', 'Cheval passion', 'Save the planet', 'Wild & free', 'Sauvage', 'Mon chien d’abord'],
  food: ['Pizza lover', 'But first, coffee', 'Taco Tuesday', 'Chef cuisinier', 'Gourmand assumé', 'Burger time', 'Sushi addict', 'Croissant club', 'Je mange donc je suis', 'Couscous royal', 'Team chocolat', 'Healthy', 'BBQ master', 'Apéro saucisson'],
  school: ['Classe de 2026', 'Diplômé !', 'Promo 2026', 'Bac en poche', 'Rentrée', 'Maîtresse d’amour', 'Meilleur prof', 'Merci maîtresse', 'Étudiant en galère', 'Fin d’année', 'Graduation', 'Master obtenu', 'Future infirmière', 'Docteur en devenir'],
};

const EN: Book = {
  birthday: ['Happy Birthday', 'Born in 1990', 'Limited edition', 'Officially 30', 'Birthday king', 'Birthday queen', 'Birthday squad', 'Finally 18', 'Vintage since 1985', 'Level up: 40', 'Happy Birthday Dad', 'This girl is 20', 'Age: legendary', 'Birthday crew'],
  family: ['Best Dad ever', 'Super Mom', 'World’s best grandma', 'Golden grandpa', 'Family team', 'Mini me', 'Big brother', 'Little sister', 'Like father like son', 'Family first', 'Mom to be', 'Dad to be', 'Cool uncle', 'Awesome aunt'],
  wedding: ['Team bride', 'Team groom', 'Just married', 'Bachelorette', 'Bachelor party', 'Bride to be', 'Bridesmaid', 'Best man', 'Yes forever', 'Mr & Mrs', 'Bride squad', 'Last night of freedom', 'In love since 2015', 'Save the date'],
  love: ['I love you', 'My heart', 'Love', 'You + Me', 'Forever', 'Soulmate', 'Endless love', 'Crazy in love', 'My darling', 'My sweetheart', 'Couple goals', 'Forever together', 'My other half', 'Love you to the moon'],
  sport: ['Team runner', 'No pain no gain', 'Champion', 'Number one fan', 'Go team', 'Gym addict', 'Ride or die', 'Finisher', 'Born to run', 'Coach', 'Captain', 'Football club', 'Basketball forever', 'Victory!'],
  humour: ['Not a morning person', 'Coffee first', 'Nap expert', 'I can’t, I have plans', 'Airplane mode', 'Chief of nothing', 'I’ve got this', 'Almost weekend', 'Professional procrastinator', 'Do not disturb', 'Here for the snacks', 'Tired but stylish', 'Error 404: motivation', 'Low battery'],
  motivation: ['Never give up', 'Believe in yourself', 'Dream big', 'Just do it', 'Be yourself', 'Stay positive', 'Keep going', 'Nothing is impossible', 'Good vibes only', 'Make it happen', 'Stronger every day', 'Hustle', 'Dare', 'The best is yet to come'],
  party: ['Let’s party', 'Happy hour', 'Party team', 'Party squad', 'Dance all night', 'Night out', 'Party club', 'Last party', 'Cheers!', 'Bottoms up', 'Night crew', 'Good times', 'Weekend mode', 'Festival vibes'],
  holidays: ['Merry Christmas', 'Ho ho ho', 'Happy New Year 2027', 'Happy Halloween', 'Trick or treat', 'Happy Easter', 'Father’s Day', 'Mother’s Day', 'Valentine’s Day', 'Ramadan Mubarak', 'Eid Mubarak', 'Ugly Christmas sweater', 'Official elf', 'Holiday mode'],
  team: ['Staff', 'Team building 2026', 'Dream team', 'Customer care', 'Volunteer', 'Event crew', 'Crew', 'Security', 'Your logo here', 'Since 2026', 'Handmade', 'Made with love', 'Artisan', 'Your brand name'],
  travel: ['Adventure awaits', 'Wanderlust', 'Road trip 2026', 'Sun, sea & sand', 'Mountain lover', 'Explore more', 'Paris', 'London', 'New York', 'Tokyo', 'Dubai', 'Barcelona', 'Bon voyage', 'Vacation'],
  music: ['Music lover', 'Rock’n’roll', 'Hip-hop forever', 'Play it loud', 'DJ', 'On air', 'Live tour 2026', 'Groupie', 'Keep calm and play guitar', 'Bass face', 'Jazz club', 'Vinyl addict', 'Concert crew', 'Music maestro'],
  gaming: ['Game over', 'Player 1', 'Level up', 'Just one more game', 'Gamer', 'Respawn', 'GG', 'Press start', 'Noob', 'Pro gamer', 'AFK', 'Victory royale', 'Loading…', 'Final boss'],
  animals: ['Dog lover', 'Cat mom', 'My cat is my boss', 'Paws & love', 'Team dog', 'Team cat', 'Crazy cat lady', 'Woof', 'Meow', 'Horse lover', 'Save the planet', 'Wild & free', 'Wild', 'Dogs first'],
  food: ['Pizza lover', 'But first, coffee', 'Taco Tuesday', 'Head chef', 'Foodie', 'Burger time', 'Sushi addict', 'Croissant club', 'I eat therefore I am', 'Spice lover', 'Team chocolate', 'Healthy', 'BBQ master', 'Snack time'],
  school: ['Class of 2026', 'Graduated!', 'Class of 26', 'Exams done', 'Back to school', 'Best teacher', 'Teacher of the year', 'Thank you teacher', 'Broke student', 'Last day of school', 'Graduation', 'Master’s degree', 'Future nurse', 'Doctor in progress'],
};

export const PHRASE_CATEGORIES = Object.keys(FR) as PhraseCategory[];

export function phrases(lang: string): Book {
  return lang.toLowerCase().startsWith('fr') ? FR : EN;
}
