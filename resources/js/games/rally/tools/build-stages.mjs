/*
 | Builds the stage catalogue.
 |
 |     npm run build:stages
 |
 | Each stage below is a handful of points. This turns them into a smooth road
 | sampled every five metres, lays it on the terrain, sends the automatic driver
 | down it in every weather to find a par time and to prove it can be finished,
 | and writes one JSON file per stage plus the manifest the server reads. How a
 | stage is built and checked is in stage-lib.mjs.
 |
 | The output is committed. Nothing on the server runs JavaScript: it only reads
 | the JSON this produces, which is also exactly what the game is handed. One
 | file, two readers, so they cannot disagree about how long a stage is.
 |
 | Run it again after changing a stage here, or after changing anything in sim/
 | that affects how fast the car is, since par times come from driving it.
 |
 | s01 was placed by hand. The other eleven began as seeded random walks, kept
 | where they passed every check; their points are written out in full so they
 | can be moved by hand like any other. Changing s01 invalidates the recorded
 | runs under tests/Fixtures/rally, which were driven on it.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { TOP_SPEED } from '../sim/car.js';
import { STEP, buildStage, describe } from './stage-lib.mjs';

const OUTPUT = resolve(dirname(fileURLToPath(import.meta.url)), '../../../../games/rally/stages');

/*
 | The stages. `path` is in arbitrary units; it is scaled so the finished road
 | comes out at `length` metres, which is the easy way to move a par time.
 |
 | Names are our own. Keep it that way.
 */
const STAGES = [
    {
        id: 's01',
        name: 'Rabung Angin',
        surface: 'tarmac',
        seed: 41027,
        length: 2250,
        path: [
            [0, 0], [0, 130], [35, 265], [125, 345], [250, 360], [335, 300], [345, 200],
            [300, 120], [330, 35], [435, 5], [545, 60], [585, 170], [540, 285], [565, 385],
            [665, 445], [790, 430], [862, 340], [850, 230], [900, 140], [1000, 108],
            [1092, 160], [1122, 270], [1082, 380], [1112, 480], [1205, 545],
        ],
    },
    {
        id: 's02',
        name: 'Lembah Kabus',
        surface: 'gravel',
        seed: 76886,
        length: 1400,
        path: [
            [0, 0], [0, 108], [-51, 183], [-22, 272], [-18, 363], [19, 442], [13, 548], [70, 594],
            [160, 600], [189, 676], [250, 751], [215, 827], [215, 931], [271, 1000], [289, 1098],
            [362, 1176], [456, 1133], [536, 1158], [616, 1188], [623, 1272], [695, 1349],
            [674, 1421], [616, 1469], [522, 1483], [466, 1555], [373, 1592],
        ],
    },
    {
        id: 's03',
        name: 'Bukit Tembaga',
        surface: 'tarmac',
        seed: 84757,
        length: 2150,
        path: [
            [0, 0], [0, 117], [23, 204], [70, 310], [40, 420], [43, 519], [-6, 603], [29, 709],
            [115, 778], [203, 815], [301, 835], [330, 929], [410, 1005], [442, 1106], [512, 1157],
            [604, 1226], [612, 1308], [576, 1405], [516, 1480], [507, 1577], [476, 1652],
            [494, 1768],
        ],
    },
    {
        id: 's04',
        name: 'Jeram Batu',
        surface: 'gravel',
        seed: 102453,
        length: 1350,
        path: [
            [0, 0], [0, 100], [58, 148], [75, 232], [103, 295], [111, 391], [180, 436], [249, 480],
            [291, 569], [348, 612], [337, 694], [407, 761], [494, 767], [589, 754], [645, 800],
            [628, 879], [671, 940], [678, 1020], [757, 1064], [841, 1025], [896, 1065], [987, 1094],
            [1006, 1189], [1053, 1241],
        ],
    },
    {
        id: 's05',
        name: 'Tanjung Senja',
        surface: 'tarmac',
        seed: 102726,
        length: 1800,
        path: [
            [0, 0], [0, 99], [35, 164], [37, 254], [79, 348], [37, 428], [56, 504], [142, 556],
            [220, 552], [250, 630], [216, 729], [256, 811], [214, 878], [159, 951], [81, 980],
            [-3, 980], [-100, 935], [-177, 975], [-269, 951], [-366, 907], [-430, 954],
            [-412, 1057], [-358, 1135], [-400, 1210], [-487, 1231], [-507, 1300],
        ],
    },
    {
        id: 's06',
        name: 'Padang Ilalang',
        surface: 'gravel',
        seed: 111514,
        length: 1850,
        path: [
            [0, 0], [0, 105], [-24, 197], [-24, 308], [-50, 413], [1, 497], [66, 555], [84, 634],
            [144, 710], [160, 800], [208, 885], [281, 920], [320, 999], [389, 1063], [487, 1083],
            [592, 1110], [688, 1098], [798, 1105], [895, 1115], [1008, 1145], [1061, 1243],
            [1148, 1294],
        ],
    },
    {
        id: 's07',
        name: 'Puncak Seroja',
        surface: 'tarmac',
        seed: 124101,
        length: 1650,
        path: [
            [0, 0], [0, 75], [25, 155], [-11, 234], [-65, 300], [-129, 365], [-219, 324],
            [-274, 375], [-273, 445], [-204, 512], [-118, 518], [-69, 583], [-6, 628], [23, 726],
            [8, 795], [37, 869], [72, 935], [34, 997], [51, 1092], [45, 1172], [60, 1250],
            [19, 1321], [13, 1389], [-49, 1462], [-112, 1433], [-176, 1407], [-273, 1393],
            [-357, 1355], [-441, 1383], [-467, 1450],
        ],
    },
    {
        id: 's08',
        name: 'Hutan Meranti',
        surface: 'gravel',
        seed: 129352,
        length: 1450,
        path: [
            [0, 0], [0, 93], [-32, 186], [-82, 241], [-108, 344], [-62, 423], [33, 472], [109, 507],
            [211, 505], [261, 600], [254, 680], [333, 745], [315, 817], [332, 899], [271, 958],
            [242, 1030], [148, 1062], [71, 1027], [-2, 993], [-93, 1034], [-182, 1076],
            [-201, 1149], [-248, 1212], [-220, 1311], [-249, 1397], [-248, 1471],
        ],
    },
    {
        id: 's09',
        name: 'Teluk Bayu',
        surface: 'tarmac',
        seed: 138271,
        length: 2200,
        path: [
            [0, 0], [0, 83], [35, 167], [118, 247], [120, 335], [170, 421], [181, 501], [248, 565],
            [354, 605], [463, 635], [560, 656], [601, 740], [609, 838], [562, 906], [548, 994],
            [578, 1105], [564, 1192], [527, 1268], [532, 1351], [590, 1443], [564, 1526],
            [566, 1632],
        ],
    },
    {
        id: 's10',
        name: 'Lurah Pasir',
        surface: 'gravel',
        seed: 139548,
        length: 1400,
        path: [
            [0, 0], [0, 83], [42, 175], [36, 254], [98, 328], [92, 407], [12, 469], [-83, 473],
            [-152, 442], [-214, 506], [-294, 525], [-366, 499], [-429, 539], [-433, 618],
            [-488, 675], [-502, 773], [-556, 854], [-607, 910], [-619, 1003], [-560, 1070],
            [-565, 1139], [-636, 1183], [-705, 1198], [-741, 1273],
        ],
    },
    {
        id: 's11',
        name: 'Gunung Lintang',
        surface: 'tarmac',
        seed: 146371,
        length: 1800,
        path: [
            [0, 0], [0, 75], [-25, 158], [-4, 251], [-27, 354], [-80, 434], [-158, 494],
            [-184, 570], [-238, 645], [-317, 609], [-368, 662], [-344, 748], [-274, 777],
            [-252, 850], [-257, 945], [-298, 1009], [-254, 1090], [-259, 1195], [-199, 1265],
            [-173, 1354], [-178, 1446], [-228, 1517], [-228, 1620], [-293, 1705], [-259, 1787],
            [-288, 1864],
        ],
    },
    {
        id: 's12',
        name: 'Sungai Ulu',
        surface: 'gravel',
        seed: 155028,
        length: 1850,
        path: [
            [0, 0], [0, 108], [16, 202], [1, 317], [13, 432], [-30, 523], [-43, 624], [-90, 712],
            [-111, 819], [-168, 886], [-252, 946], [-275, 1047], [-338, 1098], [-407, 1156],
            [-500, 1220], [-532, 1303], [-491, 1385], [-524, 1481], [-604, 1554], [-683, 1628],
            [-745, 1685], [-745, 1803],
        ],
    },];

const manifest = { top_speed_mps: TOP_SPEED, step_m: STEP, stages: [] };
let outside = 0;

mkdirSync(OUTPUT, { recursive: true });

for (const spec of STAGES) {
    const { data, report } = buildStage(spec);

    console.log(describe(data, report));

    if (!report.inRange) {
        outside++;
        console.warn(`   par is outside 60 to 90 seconds; change "length" for ${data.id}.`);
    }

    writeFileSync(resolve(OUTPUT, `${data.id}.json`), JSON.stringify(data) + '\n');

    manifest.stages.push({
        id: data.id,
        name: data.name,
        surface: data.surface,
        length_m: data.length_m,
        par_ms: data.par_ms,
    });
}

writeFileSync(resolve(OUTPUT, '../stages.json'), JSON.stringify(manifest, null, 2) + '\n');

if (outside > 0) {
    process.exitCode = 1;
}
