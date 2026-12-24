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
    delivery: () => ({
        title: t('ডেলিভারি', 'Delivery'), why: t('রসিদ স্ক্যান করলেই জানা যায় কী তৈরি, কত বাকি।', 'A scan of the receipt says what is ready and what is due.'),
        steps: [t('রসিদ স্ক্যান করুন, বা ফোন নম্বর লিখুন।', 'Scan the receipt or type the phone.'), t('বাকি থাকলে আগে নিন।', 'Take the due first.'), t('F10 চেপে ছাপুন, সই নিন।', 'F10 prints; have it signed.'), t('কে নিলেন লিখে F9 চাপুন।', 'Write who takes it and press F9.')],
        stuck: [[t('রিপোর্ট তৈরি হয়নি?', 'Not ready?'), t('পাশের রেখায় দেখুন কোথায় আটকে আছে, আর রোগীকে সেই সময়টি বলুন।', 'The line beside it shows where it stands.')]],
    }),
};
