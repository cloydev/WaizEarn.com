<?php
declare(strict_types=1);
namespace PaldEarn;
/** Idempotent catalog seed used by upload initialization and the CLI. */
final class QuizCatalog {
 public static function seed(\PDO $db): void {
$insert=$db->prepare('INSERT IGNORE INTO pe_quiz_v2(id,category,question,choices_json,answer_index,explanation) VALUES(?,?,?,?,?,?)');
for($i=1;$i<=240;$i++){$a=2+($i%23);$b=2+(intdiv($i,23)%9);$type=$i%6;
 [$q,$answer,$why]=match($type){0=>["What is $a + $b?",$a+$b,'Add both numbers.'],1=>["What is $a × $b?",$a*$b,'Multiply the two numbers.'],2=>["What is ".($a+$b)." − $b?",$a,'Subtract the second number.'],3=>["Complete the pattern: $a, ".($a+$b).', '.($a+2*$b).', …',$a+3*$b,"Add $b each time."],4=>["A box holds $b pencils. How many pencils are in $a boxes?",$a*$b,'Multiply boxes by pencils per box.'],default=>["What is half of ".(2*$a).'?',$a,'Divide by two.']};
    $choices=[$answer,$answer+1,$answer+3,max(0,$answer-1)];$shift=$i%4;for($k=0;$k<$shift;$k++)array_push($choices,array_shift($choices));$index=array_search($answer,$choices,true);$insert->execute([$i,$type===3?'logic':'math',$q,DB::json(array_map('strval',$choices)),$index,$why]);}
$curated=[
 ['language','Which is the plural of child?',['children','childs','childes','childrens'],0,'The irregular plural of child is children.'],
 ['language','Which word is closest in meaning to quick?',['fast','quiet','heavy','late'],0,'Quick and fast both describe speed.'],
 ['language','Which word is the opposite of ancient?',['modern','old','early','historic'],0,'Modern contrasts with ancient.'],
 ['language','Choose the article: ___ apple.',['an','a','thee','somebody'],0,'An precedes the vowel sound at the start of apple.'],
 ['language','Which mark normally ends a direct question?',['?',';',',',':'],0,'A question mark ends a direct question.'],
 ['language','Which word is the verb in “Birds jump over branches”?',['jump','Birds','branches','over'],0,'Jump is the action verb in this sentence.'],
 ['language','Which word is a subject pronoun?',['we','our','ours','us'],0,'We is a subject pronoun.'],
 ['language','Which word comes first alphabetically?',['apple','banana','carrot','date'],0,'A comes before B, C and D.'],
 ['language','Complete the word: b _ _ k.',['oo','aa','ee','ii'],0,'Book is spelled b-o-o-k.'],
 ['language','Which is the past tense of go?',['went','goed','goneing','going'],0,'Went is the simple past tense of go.'],
 ['language','Which word has the same meaning as begin?',['start','finish','stop','close'],0,'Begin and start are synonyms.'],
 ['language','Which is a complete sentence?',['Birds can fly.','Under the table','A very blue','Because the'],0,'Birds can fly has a subject and a complete predicate.'],
 ['language','Which spelling is correct?',['because','becaus','becuase','beacuse'],0,'Because is the standard spelling.'],
 ['language','Which word is the adjective in “the bright lamp”?',['bright','lamp','the','none'],0,'Bright describes the noun lamp.'],
 ['language','Choose the contraction of do not.',["don’t","doesn’t","didn’t","won’t"],0,'Don’t combines do and not.'],
 ['language','Complete: She ___ a book every week.',['reads','readed','reading','readen'],0,'The third-person singular present form is reads.'],
 ['language','Which word has three letters?',['sun','moon','earth','star'],0,'Sun contains s, u and n.'],
 ['language','What letter immediately follows M in the English alphabet?',['N','L','O','K'],0,'The sequence is L, M, N, O.'],
 ['language','What is the usual plural for the animal mouse?',['mice','mouses','mousees','mices'],0,'The usual plural for the animal mouse is mice.'],
 ['language','Which word is the opposite of empty?',['full','open','clear','wide'],0,'Full and empty describe opposite states.'],
 ['general','How many minutes are in one hour?',['60','24','100','30'],0,'An hour is sixty minutes.'],
 ['general','How many days are in one week?',['7','6','8','10'],0,'A week contains seven days.'],
 ['general','How many meters equal one kilometer?',['1000','100','10','10000'],0,'Kilo denotes one thousand.'],
 ['general','How many sides does a hexagon have?',['6','5','7','8'],0,'A hexagon has six sides.'],
 ['general','How many right angles does a rectangle have?',['4','2','1','3'],0,'Each of a rectangle’s four angles is a right angle.'],
 ['general','Which direction is labeled N on a compass?',['north','south','east','west'],0,'N abbreviates north.'],
 ['general','How many months make one calendar year?',['12','10','11','13'],0,'A calendar year contains twelve months.'],
 ['general','How many items make one dozen?',['12','10','24','6'],0,'One dozen means twelve items.'],
 ['general','Which number is an even number?',['18','17','19','21'],0,'Eighteen divides by two without a remainder.'],
 ['general','Which shape has no straight sides?',['circle','triangle','rectangle','pentagon'],0,'A circle has a curved boundary.'],
 ['science','Which planet is often called the Red Planet?',['Mars','Venus','Neptune','Mercury'],0,'Iron-bearing minerals give Mars its reddish appearance.'],
 ['science','What kind of object is the Sun?',['a star','a planet','a moon','a comet'],0,'The Sun is the star at the center of our solar system.'],
 ['science','What mainly causes day and night on Earth?',['Earth’s rotation','the Moon’s rotation','ocean tides','cloud movement'],0,'Earth turns, bringing different regions toward and away from sunlight.'],
 ['science','Why can we see the Moon shine?',['It reflects sunlight.','It burns like the Sun.','It is a lamp.','It produces daylight.'],0,'The Moon reflects light from the Sun.'],
 ['science','What does Earth orbit?',['the Sun','Mars','the Moon','Jupiter'],0,'Earth travels around the Sun.'],
 ['science','Which is Earth’s natural satellite?',['the Moon','Venus','the Sun','Saturn'],0,'The Moon is Earth’s natural satellite.'],
 ['science','What is water in its solid state commonly called?',['ice','steam','mist','rain'],0,'Ice is solid water.'],
 ['science','Which body part pumps blood through the human body?',['heart','stomach','skin','ear'],0,'The heart pumps blood through the circulatory system.'],
 ['science','Which sense primarily uses the eyes?',['sight','hearing','taste','smell'],0,'Eyes receive light for vision.'],
 ['science','What energy source do green plants commonly use for photosynthesis?',['sunlight','sound','magnetism','wind pressure'],0,'Photosynthesis uses light energy.'],
];
foreach($curated as $i=>[$category,$question,$choices,$answer,$explanation]){$shift=$i%4;for($j=0;$j<$shift;$j++)array_push($choices,array_shift($choices));$answer=($answer-$shift+4)%4;$insert->execute([241+$i,$category,$question,DB::json($choices),$answer,$explanation]);}

 }
}
