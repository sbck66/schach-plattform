"""Übersetzt die englischen Eröffnungsnamen (lichess-org/chess-openings) ins Deutsche, so gut es regelbasiert geht."""
import re

FAMILIES = {
    "Sicilian Defense": "Sizilianische Verteidigung",
    "Ruy Lopez": "Spanische Partie",
    "French Defense": "Französische Verteidigung",
    "Queen's Gambit Declined": "Abgelehntes Damengambit",
    "Queen's Gambit Accepted": "Angenommenes Damengambit",
    "Queen's Gambit": "Damengambit",
    "Italian Game": "Italienische Partie",
    "English Opening": "Englische Eröffnung",
    "King's Gambit Accepted": "Angenommenes Königsgambit",
    "King's Gambit Declined": "Abgelehntes Königsgambit",
    "King's Gambit": "Königsgambit",
    "King's Indian Defense": "Königsindische Verteidigung",
    "King's Indian Attack": "Königsindischer Angriff",
    "Caro-Kann Defense": "Caro-Kann-Verteidigung",
    "Nimzo-Indian Defense": "Nimzowitsch-Indische Verteidigung",
    "Queen's Pawn Game": "Damenbauernspiel",
    "Queen's Pawn": "Damenbauernspiel",
    "Semi-Slav Defense": "Halbslawische Verteidigung",
    "Semi-Slav Defense Accepted": "Halbslawische Verteidigung, angenommen",
    "Dutch Defense": "Holländische Verteidigung",
    "Benoni Defense": "Benoni-Verteidigung",
    "Grünfeld Defense": "Grünfeld-Indische Verteidigung",
    "Neo-Grünfeld Defense": "Neo-Grünfeld-Verteidigung",
    "Queen's Indian Defense": "Damenindische Verteidigung",
    "Queen's Indian Accelerated": "Damenindisch, beschleunigt",
    "Pseudo Queen's Indian Defense": "Pseudo-Damenindische Verteidigung",
    "Alekhine Defense": "Aljechin-Verteidigung",
    "Scotch Game": "Schottische Partie",
    "Indian Defense": "Indische Verteidigung",
    "Slav Defense": "Slawische Verteidigung",
    "Slav Indian": "Slawisch-Indisch",
    "Petrov's Defense": "Russische Verteidigung",
    "Four Knights Game": "Vierspringerspiel",
    "Three Knights Opening": "Dreispringerspiel",
    "Zukertort Opening": "Zukertort-Eröffnung",
    "Scandinavian Defense": "Skandinavische Verteidigung",
    "Philidor Defense": "Philidor-Verteidigung",
    "Réti Opening": "Réti-Eröffnung",
    "Nimzowitsch Defense": "Nimzowitsch-Verteidigung",
    "Vienna Game": "Wiener Partie",
    "Vienna Gambit": "Wiener Gambit",
    "Bishop's Opening": "Läuferspiel",
    "Modern Defense": "Moderne Verteidigung",
    "King's Pawn Game": "Königsbauernspiel",
    "King's Pawn Opening": "Königsbauernspiel",
    "King's Knight Opening": "Königsspringerspiel",
    "Catalan Opening": "Katalanische Eröffnung",
    "Pirc Defense": "Pirc-Verteidigung",
    "Bird Opening": "Bird-Eröffnung",
    "Tarrasch Defense": "Tarrasch-Verteidigung",
    "Polish Opening": "Polnische Eröffnung",
    "Polish Defense": "Polnische Verteidigung",
    "Bogo-Indian Defense": "Bogoljubow-Indische Verteidigung",
    "Hungarian Opening": "Ungarische Eröffnung",
    "Center Game": "Mittelgambit",
    "Latvian Gambit": "Lettisches Gambit",
    "Ponziani Opening": "Ponziani-Eröffnung",
    "Old Indian Defense": "Altindische Verteidigung",
    "East Indian Defense": "Ostindische Verteidigung",
    "Trompowsky Attack": "Trompowsky-Angriff",
    "Benko Gambit": "Wolga-Benkö-Gambit",
    "Danish Gambit": "Nordisches Gambit",
    "English Defense": "Englische Verteidigung",
    "Nimzo-Larsen Attack": "Nimzowitsch-Larsen-Angriff",
    "Hippopotamus Defense": "Nilpferd-Verteidigung",
    "Kangaroo Defense": "Känguru-Verteidigung",
    "Elephant Gambit": "Elefantengambit",
    "Blumenfeld Countergambit": "Blumenfeld-Gambit",
    "Mexican Defense": "Mexikanische Verteidigung",
    "Portuguese Opening": "Portugiesische Eröffnung",
    "Australian Defense": "Australische Verteidigung",
    "Czech Defense": "Tschechische Verteidigung",
    "Basque Opening": "Baskische Eröffnung",
    "Rat Defense": "Ratten-Verteidigung",
    "Lion Defense": "Löwen-Verteidigung",
    "Irish Gambit": "Irisches Gambit",
    "English Orangutan": "Orang-Utan (Sokolski)",
    "Polish Opening, with d5": "Polnische Eröffnung, mit d5",
}

PHRASES = {
    "Main Line": "Hauptvariante",
    "Closed": "Geschlossene Variante",
    "Open": "Offene Variante",
    "Exchange Variation": "Abtauschvariante",
    "Advance Variation": "Vorstoßvariante",
    "Classical Variation": "Klassische Variante",
    "Classical Defense": "Klassische Verteidigung",
    "Classical Attack": "Klassischer Angriff",
    "Classical System": "Klassisches System",
    "Classical": "Klassisch",
    "Modern Variation": "Moderne Variante",
    "Modern Line": "Moderne Linie",
    "Modern Attack": "Moderner Angriff",
    "Modern Defense": "Moderne Verteidigung",
    "Fianchetto Variation": "Fianchetto-Variante",
    "Fianchetto Line": "Fianchetto-Linie",
    "Fianchetto Defense": "Fianchetto-Verteidigung",
    "Symmetrical Variation": "Symmetrische Variante",
    "Normal Variation": "Normalvariante",
    "King's English Variation": "Königsenglisch",
    "Two Knights Defense": "Zweispringerspiel im Nachzuge",
    "Two Knights Variation": "Zweispringer-Variante",
    "Three Knights Variation": "Dreispringer-Variante",
    "Four Knights Variation": "Vierspringer-Variante",
    "Morphy Defense": "Morphy-Verteidigung",
    "Berlin Defense": "Berliner Verteidigung",
    "Orthodox Defense": "Orthodoxe Verteidigung",
    "Orthodox Variation": "Orthodoxe Variante",
    "Dragon Variation": "Drachenvariante",
    "Accelerated Dragon": "Beschleunigter Drache",
    "Poisoned Pawn Variation": "Variante mit dem vergifteten Bauern",
    "Retreat Variation": "Rückzugsvariante",
    "Positional Variation": "Positionelle Variante",
    "Quiet Variation": "Ruhige Variante",
    "Traditional Variation": "Traditionelle Variante",
    "Central Variation": "Zentrumsvariante",
    "Closed Variation": "Geschlossene Variante",
    "Open Defense": "Offene Verteidigung",
    "Open System": "Offenes System",
    "Four Pawns Attack": "Vierbauernangriff",
    "Spanish Variation": "Spanische Variante",
    "Russian Variation": "Russische Variante",
    "Scandinavian Variation": "Skandinavische Variante",
    "Dutch Variation": "Holländische Variante",
    "Czech Variation": "Tschechische Variante",
    "Moscow Variation": "Moskauer Variante",
    "Leningrad Variation": "Leningrader Variante",
    "St. Petersburg Variation": "Petersburger Variante",
    "Yugoslav Attack": "Jugoslawischer Angriff",
    "Yugoslav Variation": "Jugoslawische Variante",
    "English Attack": "Englischer Angriff",
    "Austrian Attack": "Österreichischer Angriff",
    "Anglo-Indian Defense": "Anglo-Indische Verteidigung",
    "Anglo-Slav Variation": "Anglo-Slawische Variante",
    "Wing Gambit": "Flügelgambit",
    "Bishop's Gambit": "Läufergambit",
    "Scotch Gambit": "Schottisches Gambit",
    "Scotch Variation": "Schottische Variante",
    "Portuguese Gambit": "Portugiesisches Gambit",
    "Ultra-Delayed Exchange Variation": "Stark verzögerte Abtauschvariante",
    "Semi-Tarrasch Defense": "Halb-Tarrasch-Verteidigung",
    "Maróczy Bind": "Maróczy-Aufbau",
    "Poisoned Pawn": "Vergifteter Bauer",
    "King's Pawn Line": "Königsbauern-Linie",
    "Sicilian": "Sizilianisch",
    "Stonewall Variation": "Stonewall-Variante",
    "Neo-Catalan Declined": "Neo-Katalanisch, abgelehnt",
    "Evans Gambit Declined": "Abgelehntes Evansgambit",
    "Evans Gambit": "Evansgambit",
    "Budapest Gambit Accepted": "Budapester Gambit, angenommen",
}

SUFFIX = [
    ("Countergambit", "Gegengambit"),
    ("Variation", "Variante"),
    ("Defense", "Verteidigung"),
    ("Attack", "Angriff"),
    ("Gambit", "Gambit"),
    ("Opening", "Eröffnung"),
    ("System", "System"),
    ("Line", "Linie"),
    ("Game", "Partie"),
    ("Formation", "Aufbau"),
    ("Trap", "Falle"),
]


ENGLISH = set("""Two Three Four Pawns Pawn Knights Knight Bishop Bishops Delayed Exchange Sharp Original Battery Reversed
Accelerated Early Late Double Main Old New Normal Long Short Quiet Wild Fast Slow Big Little Hedgehog Hyper Advance
Center Central King Queen Closed Open Modern Classical Declined Accepted Countergambit Defense Attack Gambit Line
Variation System Deferred Anti Counter Black White Back Rank Hanging Poisoned Gambit Fianchetto""".split())


def _phrase(p: str) -> str:
    p = p.strip()
    if p in PHRASES:
        return PHRASES[p]
    if p in FAMILIES:
        return FAMILIES[p]
    m = re.fullmatch(r"(.+) (Accepted|Declined)", p)
    if m:
        return _phrase(m.group(1)) + (", angenommen" if m.group(2) == "Accepted" else ", abgelehnt")
    if p.startswith("with "):
        return "mit " + p[5:]
    for en, de in SUFFIX:
        if p.endswith(" " + en):
            pre = p[: -len(en) - 1]
            if set(pre.split()) & ENGLISH:
                return p  # beschreibende englische Namen lieber unverändert lassen
            if re.fullmatch(r"[A-ZÀ-Ý][\w.\-'À-ÿ]*( [A-ZÀ-Ý][\w.\-'À-ÿ]*)*", pre) and "'s" not in pre:
                return pre.replace(" ", "-") + "-" + de
            return p
    return p


def translate(name: str) -> str:
    fam, _, rest = name.partition(":")
    if fam in FAMILIES:
        out = FAMILIES[fam]
    else:
        # Familienname kann selbst „X, with Y“ enthalten
        out = ", ".join(_phrase(x) for x in fam.split(","))
    if rest:
        out += ": " + ", ".join(_phrase(x) for x in rest.split(","))
    return out
