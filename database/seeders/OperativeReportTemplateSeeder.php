<?php

namespace Database\Seeders;

use App\Models\OperativeReportTemplate;
use Illuminate\Database\Seeder;

class OperativeReportTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'title_en' => 'Brachioplasty and gynecomastia',
                'title_ar' => null,
                'category' => 'جراحة التجميل',
                'body' => implode("\n", [
                    '-under GA/ETT',
                    '-supine position with abducted both arms',
                    '-cirumareolar incision of Lt.And Rt. Breast',
                    '-Subcutaneous mastectomy done',
                    '-Two Jackson pratt drain placed at the bed of breast',
                    '-then Elleptical incision at the lower aspect of both arms',
                    '-excision of excess skin and fatt',
                    '-Brachioplasty done',
                    '-Incision closed by layer',
                    '-Dressing .',
                ]),
            ],
            [
                'title_en' => 'Branchial cyst excision',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    '- Under GA/ETT',
                    '-Reverse Trendelenburg position with pillow underneath shoulder and doughnut under occipit with slight telting of the head towards Lt. side',
                    '- Transverse Rt. submandibular incision',
                    '-Identify acystic lesion conataining Turbid whitish fluid',
                    '- excisin of the cyst completely',
                    '-Secure Hemostasis',
                    '-Wash of the wound by NS',
                    '- Incision closed by layer',
                    '-Dressing',
                ]),
            ],
            [
                'title_en' => 'Brazilian butt lift',
                'title_ar' => null,
                'category' => 'جراحة التجميل',
                'body' => implode("\n", [
                    'Under G.A',
                    'Infusion of 2000 ml NS+1:1000.000 Adrenalin in the abdomen and flanks',
                    'Infusion of 1500 ml NS+1:1000.000 Adrenalin in the back',
                    'Liposuction of 3000 ml from abdomen + 1500 ml from back',
                    'Fat washed and prepared for injection',
                    'Buttock injection in the subcutaneous plane done of about 750 ml in each site',
                    'Closure of injection site',
                    'Dressing and bandaging',
                ]),
            ],
            [
                'title_en' => 'Breast Augmentation',
                'title_ar' => 'تكبير الثدي',
                'category' => 'جراحة التجميل',
                'body' => implode("\n", [
                    'UGA',
                    'infusion of 100 ml of tumscent fluid for each breast',
                    'IMF incision made about 8 cm in length',
                    'Subcutaneous dissection made,breast implant of 300cc put in .',
                    'closure in 3 layers',
                ]),
            ],
            [
                'title_en' => 'Breast Mass',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    'Under GA Supine postion',
                    'Inscion: circumaureular',
                    'exsion of the mass and send for Bx.',
                    'heamostasis',
                    'closuer',
                ]),
            ],
            [
                'title_en' => 'Breast conserving surgery',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    '- Under GA /ETT',
                    '-Supine position',
                    '-After application of antiseptic and drapping of surical site',
                    '-Elleptical incision over previously incomlpetely excised mass in Lt. Breast 12 ocklock',
                    '- Excision of upper quadrant of the breast with Axillary clearence.',
                    '- Secure hemostasis',
                    '-Redivac drain placed in the Lt. Axilla and breast bed',
                    '- Dressing .',
                ]),
            ],
            [
                'title_en' => 'Adjustable gastric band',
                'title_ar' => 'Adjustable gastric band',
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    'Under GA, ETT, reverse trendelenburg position',
                    'Veress needle inserted at palmer point',
                    'Pnemoperitoneum done',
                    'Camera ports plus other ports inserted',
                    'Small window at the angle of his done',
                    'Insertion of the AGB under guide of bougie and fixation with prolene 0.3',
                    'Hemostasis secured',
                    'Drain put',
                    'Closure of the sites of ports',
                ]),
            ],
            [
                'title_en' => 'Laparoscopic subtotal gastrectomy',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    '-Under GA/ETT',
                    '-Reverse Trendelenburg position',
                    '-Fives Trocar insertion',
                    '- after Mobilisation of the omentum from the transverse colon',
                    '-Then mobilize the stomach at the lesser curve',
                    '-Transection of the duodenum distal to the ulcer with transection of the stomach proximal to the antrum.( all transection done by stapler )',
                    '- Gastrojujenostomy with enteroenterostomy by stapler',
                    '- Extraction of the speciemen',
                    '- Leak test done which was negative .',
                    '- Tube drain placed in lt. Hypoch. area another drain placed in the pelvis',
                    '-Port site closure .',
                ]),
            ],
            [
                'title_en' => 'ABDOMINAL WALL SINUS',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    'Under GA',
                    'Excesion of infraa umbilical trocar site of previous Lap.cholecystectomy with chronic pus dischargelong tracctreaching the perinonium with alot of necrotic tissue and pus collection sample taken for C&S.',
                    'No connection to the bowel found.',
                    'Good cleaning of all granulomas and pus done ,redivac drain FG18 putted in the site.',
                    'wound closed in layers.',
                    'Sinus tract sent for HP.',
                ]),
            ],
            [
                'title_en' => 'Abscess Drainage',
                'title_ar' => null,
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    '-Under Sedation only + FM O2',
                    '-Supine position',
                    '-Removal of permanent dialysis catheter with its cuff.',
                    '-Inscision and drainage of sternal abscess.',
                    '-2 swabs were taken for culture and sensitivity.',
                    '-Ab 1 dose given.',
                    '-No Drain, No specimen',
                ]),
            ],
            [
                'title_en' => 'BILATERAL TESTICULAR BIOPSY',
                'title_ar' => null,
                'category' => 'جراحة المسالك البولية',
                'body' => implode("\n", [
                    'UNDER GA&IN SUPINE POSITION,BILATERAL TESTICULAR BIOPSY SPCIMENS TAKEN THROUGH SMALL SEPARATE SCROTAL INCISIONS BY SEPARATE KNIVES.WOUND CLOSED IN LAYERS.',
                ]),
            ],
            [
                'title_en' => 'BILATERAL COMPLETE CLEFT LIP',
                'title_ar' => null,
                'category' => 'جراحة التجميل',
                'body' => implode("\n", [
                    'BILATERAL COMPLETE CLEFT LIP WITH SEVERE DEFICIENCY OF MUSCLE AND CENTRAL SOFT TISSUE TREATED WITH LIP ADHESION',
                ]),
            ],
            [
                'title_en' => 'BIPOLAR HIP REPLACEMENT',
                'title_ar' => null,
                'category' => 'جراحة العظام والكسور',
                'body' => implode("\n", [
                    'general anesthesia',
                    'LAT POSITION',
                    'POSTEROLATERAL APPRAOCH TO THE HIP',
                    'REMOVAL OF FRACTURED NECK FEMUR',
                    'CEMENTED STEM WITH BIPOLAR HEAD AND CUP',
                    'STEM 16',
                    'CUP 48',
                    'HEAD LARGE',
                    'WASH',
                    'HAEMOSTASIS',
                    'SUTURING IN LAYERS',
                    'DRESSING',
                ]),
            ],
            [
                'title_en' => 'Back liposuction',
                'title_ar' => 'شفط شحوم الظهر',
                'category' => 'جراحة التجميل',
                'body' => implode("\n", [
                    'UGA',
                    'prone position',
                    'infusion of 2000ml of tumscent solution to back',
                    'liposuction done of 3000ml',
                    'excess skin excision about 8cm from lower back with buttock lift',
                    'closure in 3 layers done',
                    'dressing.',
                ]),
            ],
            [
                'title_en' => 'Bariclip',
                'title_ar' => 'Bariclip',
                'category' => 'الجراحة العامة',
                'body' => implode("\n", [
                    'Under GA, ETT, reverse trendelenburg position',
                    'Veress needle inserted at palmer point',
                    'Pnemoperitoneum done',
                    'Camera ports plus other ports inserted',
                    'Small window at the angle of his and the greater amentum done',
                    'Fixation of the bariclip done with prolene 0.3 anteriorly and posteriorly under guide of bougie',
                    'Anterior proximal gastric wrap and posterior distal gastric wrap done',
                    'Antral plication done',
                    'Hemostasis secured',
                    'Drain put',
                    'Closure of the sites of ports',
                ]),
            ],
        ];

        foreach ($templates as $tpl) {
            OperativeReportTemplate::updateOrCreate(
                ['title_en' => $tpl['title_en']],
                [
                    'title_ar' => $tpl['title_ar'],
                    'category' => $tpl['category'],
                    'body' => $tpl['body'],
                    'is_active' => true,
                ]
            );
        }
    }
}
