import { t } from './base';

export type Guide = { title: string; why: string; steps: string[]; stuck: [string, string][] };
export const GUIDES: Record<string, () => Guide> = {
    reception: () => ({
        title: t('রিসেপশনের কাজ', 'The reception'), why: t('একটি ঘরেই পুরো বিল লেখা যায়, মাউস লাগে না।', 'The whole bill is written in one line, without a mouse.'),
        steps: [t('ওপরের বড় ঘরে রোগীর ফোন, তারপর টেস্টের কোড লিখুন: 01712345678 cbc cre lip। কোড মনে না থাকলে নামের শুরুটা লিখে ↓ আর Enter।', 'Type the phone and then the codes: 01712345678 cbc cre lip. When you do not know a code, type the start of the name, then ↓ and Enter.'), t('Enter চাপুন। ওই ফোনের রোগীরা দেখা যাবে; নাম ও বয়স জিজ্ঞেস করে বাছুন। নতুন হলে নাম, বয়স ও লিঙ্গ লিখুন।', 'Press Enter. Patients of that phone appear; ask name and age and choose. For someone new, type name, age and sex.'), t('নেওয়া টাকা লিখুন। পুরো নগদ হলে F8।', 'Type the money taken. F8 for all of it in cash.'), t('F9 চাপুন: বিল শেষ, রসিদ ছাপা। F10 চাপলে টিউবের লেবেল।', 'F9 finishes and prints the receipt, F10 prints the labels.'), t('F2 চাপলে পরের রোগী।', 'F2 for the next patient.'), t('দিন শেষে F6 চেপে টাকা গুনে শিফট বন্ধ করুন।', 'At the end press F6, count the money and close the shift.')],
        stuck: [[t('ইন্টারনেট নেই?', 'No internet?'), t('বিল করতে থাকুন। ওপরে লেখা থাকবে কয়টি পাঠানো বাকি, সংযোগ এলে নিজেই যাবে।', 'Go on. The top shows how many wait; they go by themselves.')], [t('দাম বসানো নেই?', 'No price?'), t('মালিক সেটিংসে "দাম" থেকে বসাবেন।', 'The owner sets it under Settings, Prices.')], [t('ভুল বিল?', 'A wrong bill?'), t('নিচের তালিকায় বিলটি খুলে "টেস্ট বাতিল" চাপুন।', 'Open it below and press "Cancel a test".')]],
    }),
    samples: () => ({
        title: t('নমুনার কাজ', 'Samples'), why: t('ভুল মানুষের নমুনা যেন না হয়, তাই রোগী সামনে থাকতেই লেবেল ও স্ক্যান।', 'Label and scan beside the patient, so no sample is anyone else’s.'),
        steps: [t('রোগীকে নিজের নাম ও বয়স বলতে বলুন। আপনি আগে নাম বলবেন না।', 'Ask the patient to say name and age. Do not say it first.'), t('টিউবে লেবেল লাগিয়ে স্ক্যান করুন। পর্দার নাম মিললে বড় বোতামটি চাপুন।', 'Label the tube and scan it. When the name matches press the large button.'), t('ল্যাবে টিউব এলে আবার স্ক্যান করুন। যে খোপের নম্বর দেখাবে সেখানে রাখুন।', 'In the laboratory scan again and put the tube in the place shown.'), t('জমাট, ভাঙা বা কম হলে "নমুনা চলবে না" চাপুন। কাউন্টার জানবে, রোগীর আবার টাকা লাগবে না।', 'For a clotted, hemolysed or short sample press "not usable". The patient does not pay again.')],
        stuck: [[t('স্ক্যান হচ্ছে না?', 'It does not scan?'), t('লেবেলের নিচের নম্বরটি হাতে লিখে Enter চাপুন।', 'Type the number under the bars and press Enter.')]],
    }),
    lab: () => ({
        title: t('ল্যাবের কাজ', 'The laboratory'), why: t('বাঁয়ে আসল র‍্যাকের মতো তালিকা, মাঝে ফল, ডানে আগের ফল।', 'The rack on the left, the result in the middle, earlier results on the right.'),
        steps: [t('টিউব স্ক্যান করুন, বা র‍্যাকে চাপুন। ফাঁকা খোপ মানে নমুনা আসেনি।', 'Scan a tube or press it in the rack. A hollow place means it has not come.'), t('ফল লিখে Enter চাপলে পরের ঘর। হিসাবের ঘর নিজে ভরবে।', 'Enter moves to the next field. Calculated fields fill themselves.'), t('"ফল রাখুন", তারপর "যাচাই করলাম"। PageDown চাপলে পরের টেস্ট।', '"Save", then "Verified". PageDown for the next test.'), t('লাল ফিতা এলে আগে ফোন করুন, তারপর কাকে জানালেন লিখুন।', 'When the red strip shows, call first and then note whom you told.'), t('সকালে "কন্ট্রোল" থেকে কন্ট্রোলের মান লিখুন। বাতিল হলে ওই টেস্ট আটকে থাকবে।', 'Enter the controls in the morning. A rejected control stops that test.')],
        stuck: [[t('"আগের ফল থেকে বড় পার্থক্য"?', '"Far from the result before"?'), t('নাম ও লেবেল মিলিয়ে দেখুন, দরকারে আবার পরীক্ষা করুন, তারপর কী পেলেন লিখুন।', 'Check name and label, repeat if needed, and write what you found.')]],
    }),
    sign: () => ({
        title: t('যাচাই ও সই', 'Verify and sign'), why: t('মাঝের কাগজটি ঠিক যেমন ছাপা হবে তেমন।', 'The paper in the middle is exactly what will be printed.'),
        steps: [t('J ও K দিয়ে পরের ও আগের রিপোর্ট।', 'J and K move through the list.'), t('ডানে কোনো বাধা লেখা থাকলে আগে সেটি মেটান।', 'Clear what stands on the right first.'), t('Enter চেপে PIN দিন। রিপোর্ট অনুমোদন হলো।', 'Press Enter and give your PIN.'), t('P চেপে ছাপুন, হাতে সই করুন। সই করা কাগজের ছবি "সই করা কাগজ" থেকে দিলে QR দেখে নিজেই জায়গামতো বসবে।', 'P prints it. Sign by hand; give the picture under "Signed papers" and the QR finds its place.')],
        stuck: [[t('অনুমোদনের পরে ভুল পেলে?', 'A mistake after approval?'), t('রিপোর্ট বদলায় না। "সংশোধন" চাপলে নতুন সংস্করণ হয়, আর পুরোনোটি যিনি নিয়েছেন তাঁকে জানানোর তালিকা তৈরি হয়।', 'The report never changes. "Correct" makes a new version and lists who must be told.')]],
    }),
    imaging: () => ({
        title: t('ইমেজিং', 'Imaging'), why: t('ছবি নেওয়া থেকে রিপোর্ট লেখা, একই তালিকায়।', 'From taking the picture to writing the report, in one list.'),
        steps: [t('রোগীর নাম মিলিয়ে "ছবি নেওয়া হলো" চাপুন। এক্স-রে ও সিটিতে গর্ভবতী কি না আগে জিজ্ঞেস করুন।', 'Check the name and press "Picture taken". Before X-ray and CT, ask about pregnancy.'), t('নিজের template বাছুন, মাপ বসান, আর যা পেয়েছেন লিখুন।', 'Choose your template, fill the measurements and write what you found.'), t('রেখে দিলে যাচাই ও সইয়ের ডেস্কে যায়।', 'Once saved it goes to the signing desk.')],
        stuck: [[t('সই হচ্ছে না?', 'It cannot be signed?'), t('ফাঁকা মাপের ঘর আর "সব দেখা হয়েছে" টিকটি দেখুন।', 'Look for an empty measurement and the tick that all was seen.')]],
    }),
    serials: () => ({
        title: t('ডাক্তারের সিরিয়াল', 'Serials'), why: t('কে কত নম্বরে, কখন দেখানো হবে, সব এক তালিকায়।', 'Who has which number and about when, in one list.'),
        steps: [t('F2 চেপে ফোন বা নাম লিখুন, সিরিয়াল দিন।', 'Press F2, type a phone or name, and give the serial.'), t('রোগী এলে "এসেছেন" চাপুন। আগে আসা রোগী আগে ডাক পান।', 'Press "Is here" when the patient comes. Those who are here are called first.'), t('ফি নিলে রসিদ সঙ্গে সঙ্গে ছাপা হয়।', 'Taking the fee prints a receipt at once.')],
        stuck: [[t('ডাক্তার দেরি করছেন?', 'The doctor is late?'), t('"দেরি বা ছুটি" চাপুন। যাঁদের ফোন করতে হবে তাঁদের তালিকা আসবে।', 'Press "Late or away" and get the list of people to ring.')]],
    }),
    doctor: () => ({
        title: t('রোগী দেখা', 'Seeing patients'), why: t('আগের ফল, আগের ব্যবস্থাপত্র আর নতুন লেখা এক পাতায়।', 'Earlier results, earlier prescriptions and the new one on one page.'),
        steps: [t('F2 চাপলে পরের রোগী খোলে।', 'F2 opens the next patient.'), t('ওষুধের নামের দুই অক্ষর লিখে Enter। নিয়ম আপনি একবার লিখে তালিকায় রাখলে পরের বার নিজে আসবে।', 'Two letters of a medicine and Enter. What you once kept in your list comes back.'), t('F9 চাপলে ব্যবস্থাপত্র ছাপা হয়, আর লেখা টেস্ট রিসেপশনে চলে যায়।', 'F9 prints, and the tests you wrote go to the reception.')],
        stuck: [[t('ওষুধ নিজে থেকে আসে না?', 'No medicine is offered?'), t('সফটওয়্যার কোনো ওষুধ বা ডোজ বলে না। নামের পাশে + চেপে নিজের তালিকা বানান।', 'The software never suggests a medicine or dose. Press + beside a name to build your own list.')]],
    }),
    delivery: () => ({
        title: t('ডেলিভারি', 'Delivery'), why: t('রসিদ স্ক্যান করলেই জানা যায় কী তৈরি, কত বাকি।', 'A scan of the receipt says what is ready and what is due.'),
        steps: [t('রসিদ স্ক্যান করুন, বা ফোন নম্বর লিখুন।', 'Scan the receipt or type the phone.'), t('বাকি থাকলে আগে নিন।', 'Take the due first.'), t('F10 চেপে ছাপুন, সই নিন।', 'F10 prints; have it signed.'), t('কে নিলেন লিখে F9 চাপুন।', 'Write who takes it and press F9.')],
        stuck: [[t('রিপোর্ট তৈরি হয়নি?', 'Not ready?'), t('পাশের রেখায় দেখুন কোথায় আটকে আছে, আর রোগীকে সেই সময়টি বলুন।', 'The line beside it shows where it stands.')]],
    }),
    ward: () => ({
        title: t('ওয়ার্ড', 'Wards'), why: t('বেডের নকশা থেকেই সব: কে কোথায়, কী দেওয়ার সময় হলো, কত টাকা হলো।', 'All from the plan of the beds: who lies where, what is due, what it costs.'),
        steps: [t('ভর্তি: খালি বেডে চাপুন বা F2। ভর্তি হলেই হাতের ফিতা ছাপে, সঙ্গে সঙ্গে পরান।', 'Admit: press a free bed or F2. The band for the wrist prints at once, put it on.'), t('ওষুধ: রোগীর পাতায় ডাক্তারের লেখা সময়ের ঘরে চাপুন। আগে হাতের ফিতা মেলান। পেরিয়ে যাওয়া সময় মোটা অক্ষরে থাকে।', 'Doses: press the time the doctor wrote. Match the band first. A time that passed stands in bold.'), t('স্বজনকে প্রতিদিন "হিসাব" থেকে কাগজ ছেপে দিন, শেষ দিনে কেউ চমকাবেন না।', 'Print the bill for the relatives each day, so the last day is no surprise.'), t('ছাড়ার সময় তিন ধাপ: ডাক্তারের সই, হিসাব, বেড ছাড়া। মা ও শিশুর ফিতার কোড মেলাতে হয়।', 'Leaving has three steps: signature, bill, bed. The codes of mother and baby must match.')],
        stuck: [[t('ওষুধের ঘর নেই?', 'No place for the dose?'), t('ডাক্তার না লিখলে ঘর আসে না। মুখের কথায় দেওয়া যায় না, ডাক্তারকে লিখতে বলুন।', 'It appears when the doctor writes it. Ask the doctor to write.')], [t('নিয়ন্ত্রিত ওষুধ আটকে আছে?', 'A controlled medicine is refused?'), t('সামনে থাকা আরেকজনের নাম বাছতে হবে, আর মজুদে মেয়াদের ভেতরের লট থাকতে হবে।', 'Choose who stands by, and have a lot in date.')], [t('বেড খালি দেখায় না?', 'The bed is not free?'), t('রোগী যাওয়ার পরে "পরিষ্কার শেষ" চাপতে হয়।', 'After a patient leaves somebody must press "Clean".')]],
    }),
    stock: () => ({
        title: t('মজুদ', 'Stock'), why: t('রিএজেন্ট শেষ হওয়ার আগে জানা যায়, আর কতটা কোথায় গেল তা মেলানো যায়।', 'You know before a reagent runs out, and where it went.'),
        steps: [t('"জিনিস ও মাপ" থেকে জিনিস লিখুন, আর এক টেস্টে কতটা লাগে বসান।', 'Under "Items and use" write the items and what one test uses.'), t('চালান এলে F2 চেপে লট ও মেয়াদসহ লিখুন।', 'Press F2 for a purchase, with lot and expiry.'), t('বোতল খুললে "আজ খুললাম" চাপুন।', 'Press "Opened today" when you open a bottle.'), t('মাসে একবার গুনে "মিলিয়ে দেখা"-তে লিখুন।', 'Count once a month and write it under "Matching".')],
        stuck: [[t('মজুদ শূন্যের নিচে?', 'Below zero?'), t('কোনো চালান লেখা বাদ পড়েছে। লিখলেই ঠিক হবে। ফল লেখা এজন্য আটকায় না।', 'A purchase was not written. Write it and it is right again; results are never held up.')]],
    }),
    money: () => ({
        title: t('হিসাব', 'Money'), why: t('বিল, কেনা, ফি আর বেতন থেকে হিসাবের বই নিজে তৈরি হয়।', 'The books write themselves from bills, purchases, fees and pay.'),
        steps: [t('"আজকের টাকা"-য় ড্রয়ার আর কাকে কত দিতে হবে দেখুন।', '"Money today" shows the drawers and what is owed.'), t('ভাড়া, বিদ্যুৎ ও অন্য খরচ "খরচ"-এ লিখুন।', 'Write rent, power and the rest under "Expenses".'), t('মাস শেষে বেতন দিন, লাভ-ক্ষতি দেখুন, তারপর মাস লক করুন।', 'At the end of a month pay the staff, read the profit and lock the month.')],
        stuck: [[t('ভুল খরচ লিখেছেন?', 'A wrong expense?'), t('"ফেরান" চাপুন। দুটি দাগই থাকবে, যোগফল ঠিক হবে।', 'Press "Take back". Both entries stay and the sum is right.')]],
    }),
    law: () => ({
        title: t('খাতা', 'Records'), why: t('লাইসেন্সের মেয়াদ, পরিদর্শনের কাগজ আর রোগীর অনুরোধ এক জায়গায়।', 'Licences, papers for an inspection and what patients ask, in one place.'),
        steps: [t('প্রতিটি লাইসেন্স মেয়াদসহ লিখুন, কাগজের ছবি দিন।', 'Write every licence with its end and add the paper.'), t('পরিদর্শক এলে "ফাইল তৈরি করুন" চাপুন।', 'When an inspector comes press "Make the file".'), t('কোন রোগ জানাতে হয় একবার বেছে দিন, এরপর প্রতিদিন তালিকা দেখুন।', 'Choose the diseases once, then look at the list each day.')],
        stuck: [[t('রোগী তথ্য মুছতে বললে?', 'A patient asks to erase?'), t('"রোগীর অনুরোধ"-এ লিখুন। কী মোছা যায় আর কী রাখতে হয় সেখানেই বলা আছে।', 'Write it under "What patients ask". It says what can go and what must stay.')]],
    }),
    owner: () => ({
        title: t('আজকের পাতা', 'The page of today'), why: t('সকালে এক নজরে: টাকা, আটকে থাকা কাজ, আর আজ কোন কোনটি দেখা দরকার।', 'One look in the morning: money, work that is stuck, and what needs you today.'),
        steps: [t('বড় সংখ্যাটি আজ হাতে আসা টাকা। পাশে বিল আর বাকি।', 'The large number is the money that came in today, with bills and dues beside it.'), t('"আজ যা দেখবেন" তালিকার লাইনে চাপলে ঠিক সেই জায়গায় যাবেন। তালিকা ফাঁকা থাকলে আজ কিছু করার নেই।', 'A line under "Look at today" takes you to the place. When it is empty nothing waits for you.'), t('"রিপোর্টের সময়" থেকে দেখুন কোন ধাপে দেরি হয়।', '"Time of reports" shows which step is slow.'), t('রাতে "দিনের হিসাব শেয়ার" চেপে নিজেকে বা অংশীদারকে WhatsApp-এ পাঠান। তাতে কোনো রোগীর নাম থাকে না।', 'At night share the day on WhatsApp. It has no name of a patient.')],
        stuck: [[t('সংখ্যা মিলছে না?', 'A number looks wrong?'), t('"হিসাব" ডেস্কে "যা জিজ্ঞেস করার" দেখুন। সেখানে বড় ছাড়, বাতিল আর ফেরত এক তালিকায়।', 'Open "Worth asking" at the money desk: large discounts, cancellations and refunds in one list.')]],
    }),
    quality: () => ({
        title: t('মান', 'Quality'), why: t('প্রতি মাসে কত নমুনা বাতিল, কত রিপোর্ট সংশোধন, আর কন্ট্রোল কেমন চলছে।', 'Rejected samples, corrected reports and controls, month by month.'),
        steps: [t('রেখা ওপরে উঠলে সেই মাসের কারণ খুঁজুন।', 'When a line rises look for the reason in that month.'), t('নমুনা বাতিলের কারণ দেখুন: জমাট বা ভাঙা বেশি হলে রক্ত নেওয়ার নিয়ম আবার শেখান।', 'Read why samples were rejected: many clotted or broken ones mean teaching the taking of blood again.'), t('কী বদলালেন তা "অভিযোগ ও ভুলের খাতা"-য় লিখে রাখুন।', 'Note what you changed in the book of complaints and mistakes.')],
        stuck: [[t('রেখা ফাঁকা?', 'No line?'), t('ওই মাসে কাজ না হলে রেখা থাকে না।', 'A month without work has none.')]],
    }),
};
