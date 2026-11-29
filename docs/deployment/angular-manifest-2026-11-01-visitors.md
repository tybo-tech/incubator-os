# Incubator OS - Visitors Deployment Angular Manifest (SHA-256)

> **Regenerated 2026-11-01.** Production build that ships the Visitors workspace.

## Build

```
npm run build                                  # production configuration
```

- Source commit: `8084705` plus the uncommitted Visitors changes (working tree)
- Output root: `dist/nodes/browser/`
- File count: **78**
- Total size: **7613849 bytes**
- Deploy target: `ftp.rbttacesd.co.za` (site `RBTAC`) -> `/app.rbttacesd.co.za/`
- Upload order: hashed chunks/styles first, `index.html` last

## Entry and primary assets

| File | Bytes | SHA-256 |
|---|---:|---|
| `index.html` | 18440 | `08421c58065485e1adbda308cda22150ce79925a6680beae8fd5d77c44792b82` |
| `main-3E2P25YF.js` | 1829133 | `d87eb756e5b38578c85e9f515070f56a49f8aca8a7b609b76cac4590cb911c77` |
| `styles-C7MJUOTV.css` | 164227 | `d74e7935e50e314882bf5054572422b8c93d7a64ad0db5d76df444cbbb09ae90` |
| `polyfills-B6TNHZQ6.js` | 34579 | `e58411db71b908616c5c212d2373e7b5ab79055c7987e0836e64b259da72507f` |
| `chunk-3SSEIKR5.js` | 57157 | `9cce51b03c52d79f829c7c6d8d7661263cbf5acfc96d57d6b787ee5f71e63ad7` |
| `chunk-3N4OGOHR.js` | 1585650 | `9bde475ec825eae8a74980c85ba7ff20acf06bb21263064d32e42704ff3c9c93` |
| `chunk-UMC36RQS.js` | 830017 | `561d320a897ea9c2c24647dc0c5c9e3a691d0ceddf15bdee393dfb83f51ef730` |
| `chunk-BXWOJ5GR.js` | 947364 | `ee64e123fbfe749295d50a1c8f22c83df294c7ffd8ac60e7a526b916693991ff` |

## Verification

- `https://app.rbttacesd.co.za/index.html` and `/visitors` return 200 and reference `main-3E2P25YF.js`.
- Live `index.html`, `main-3E2P25YF.js`, `styles-C7MJUOTV.css`, `chunk-3SSEIKR5.js`, `chunk-3N4OGOHR.js` and `chunk-UMC36RQS.js` hashes match this manifest.
- The deployed build contains **0** occurrences of `localhost:8080`.
- A clean browser context is redirected from `/visitors` to `/login` with zero console errors.
- `api/api-nodes/user/validate-session.php` returns `401` when unauthenticated.

## Rollback

- Previous live `index.html` backup: `C:\Users\User\AppData\Local\Temp\opencode\app-index-before-deploy.html`
- Previous `index.html` SHA-256: `f1b23cabaaf52f8fbd27fdabbdaab8df18a7970d74f30b088f139696c29ff0bf`
- Old hashed chunks remain on the server, so restoring the backed-up entry document is a complete rollback.

## Full build output (SHA-256 per file)

| File | Bytes | SHA-256 |
|---|---:|---|
| `chunk-23G3XNMW.js` | 1584 | `f7806fa2ca34e8d33ceec677684d8160bd5d987143886f569fa7a09f2a09793f` |
| `chunk-276AEZPP.js` | 160854 | `79cbd8cd391ddfd60f73822219c893df3125fb4712a1c62f65d6e3fd412eff19` |
| `chunk-2DFJE6QE.js` | 5720 | `de61c7926e952808e5e36f7c00473a330edc98c90434b44d627617db40c35485` |
| `chunk-2OOINKOF.js` | 309 | `c0240453bfdf2ac2083639c00f17802739cecb1bccc4e255845eebbcff3effe8` |
| `chunk-2TLHQJW6.js` | 14764 | `2582a8c9ef1f21da97f8535240cf6b02ca2ba7af56e9ad2b6bc2ca14f8867e6e` |
| `chunk-35TFW72N.js` | 5295 | `db15a0a68cff85396b048441202430b22ae8d27fd1e4ba0575b98650e5a05981` |
| `chunk-3N4OGOHR.js` | 1585650 | `9bde475ec825eae8a74980c85ba7ff20acf06bb21263064d32e42704ff3c9c93` |
| `chunk-3SSEIKR5.js` | 57157 | `9cce51b03c52d79f829c7c6d8d7661263cbf5acfc96d57d6b787ee5f71e63ad7` |
| `chunk-662C54AF.js` | 14272 | `279b12ea88384d624e0b8250e11a0cd7d4d9d81e97f7a612e1e22c8572821c54` |
| `chunk-6HOH5XMF.js` | 89833 | `b64aed11404dfb0d9852b2720e58fa0b025abf27ebb390ce66097898af36ab13` |
| `chunk-6QHDSGQT.js` | 1414 | `3157fdd98d23698be956dce0e838504da65f649bb0d7882e791edb1340fee5b1` |
| `chunk-7KGPNHFE.js` | 14758 | `772bd7d4a0261b244d3bec9d91c757ca606417ba096f3e9d8c467e31225cb160` |
| `chunk-A324HOCA.js` | 14024 | `189ae4393ce86954d13497a7655b874e4e630a3495bd69f0ba61df21be21f499` |
| `chunk-A34H6PS7.js` | 1883 | `f1ff6e8da1830a88e79f930e4fa6fae8a9db15c26155c35ddd7fb034c496476d` |
| `chunk-A5NQBLRO.js` | 57280 | `8556730467c5a35e02aab5f950a36c555ee62cb256595b4a437591b7fd022a1c` |
| `chunk-ABGKHPGI.js` | 2740 | `27c13929036fd5ceef9df39cc3c59ecd87ab6e5657c4f47a56c2a4940c9576f5` |
| `chunk-AGGVPLED.js` | 27621 | `b03f4e81b6d30481b8c12a4e51dd8f22fccd2f6ae731b569bd7f44b1e38146ce` |
| `chunk-ARUIXMXN.js` | 11706 | `9337740dceabcb2c18af1ba47c7d3ba7850f2a8da10a6b4996173fd6ac1436a9` |
| `chunk-B4IEBDJP.js` | 16508 | `1f2d6b71f0f9c1afca61bbe8c7f411db2a8bfcae721936c94a61e3fd6268ed7c` |
| `chunk-BXWOJ5GR.js` | 947364 | `ee64e123fbfe749295d50a1c8f22c83df294c7ffd8ac60e7a526b916693991ff` |
| `chunk-CDFAPSON.js` | 205014 | `409f6d4e84b872f40bcf1d17c80d59608c2a840542914f4aac286018e746367b` |
| `chunk-CNGICOHA.js` | 3847 | `cb3677ff5490e3139d799cd9198c5282a69a04477f53b9d599d9a68b14d1b315` |
| `chunk-CRA2JRDU.js` | 48260 | `9a5b982905c97a81846ca878ba2b59db8aa7ccff522f8a7a8b889ee77f28a028` |
| `chunk-CTTRHK57.js` | 14493 | `fc8b6ba32eb94fcf9845003a58f4caacf3628b4f4d83e04865cf0d133cca5902` |
| `chunk-D76TPVA6.js` | 11738 | `4f47d306628b1c84aa7128dcca55e86d4daffe26f8b6bc738d724d700deabba8` |
| `chunk-DA45Z5TA.js` | 63798 | `2c56bebd330aa67e7af52b9198e713f52693e939edf90707cfad4e0f2a6284ae` |
| `chunk-DW2DLNFQ.js` | 7055 | `3a42ad52fbef2f41c346ec7e72bf57190674727c5930839f0a2a953577443bba` |
| `chunk-EAVYIOWK.js` | 25955 | `a7a57fee14663b776eceb5f6f17289db1da37eaf9c2d61113b46610e05cb4c63` |
| `chunk-EKUIBUQT.js` | 14987 | `0ad24eb874d49eb26da395ebaddf4ef70c0340a39bb4faba229edabd27af3708` |
| `chunk-FV6LOOQ3.js` | 7248 | `7482799939a82017c63a373f0bda6335a16ccf5065c83339fb6b99b6a2868149` |
| `chunk-FWEWXMHB.js` | 15174 | `3e8b2922522a95fcca929dd64ba648a3538f6214d817016d1d31e6680a8df1cc` |
| `chunk-GCHR44QL.js` | 17914 | `f092e3433cf109ca0eb2c22ff4f5c8ab96cf7aead959254f17e5fd4fbfc092f0` |
| `chunk-HAP3K6CD.js` | 302 | `c06a0b68e0763520c5292ce7949d4700c06b5909680e7071ca1c86ca6f38cef9` |
| `chunk-HBXBDQ6W.js` | 2569 | `6a58d00233506d441ec7a97e107ccf52420876d7ae6503d4cc696be656eef8c9` |
| `chunk-HM6XG4JD.js` | 70688 | `7080dc007937fdb8c92e2979f02d24071a98a9729000229d55181613ecfc65ea` |
| `chunk-IJXDHH2B.js` | 61141 | `52333594bcde4b79febd48d860199e81cabbf5e8fec196125db6ba4bff0e78b4` |
| `chunk-IWMXU6AG.js` | 17992 | `e773e0850a6ddfd97cf6f9647012553346db1ee57483769170477f0ad3840829` |
| `chunk-JBB4KLSE.js` | 2117 | `0b19185d1042145785acb12ae47c4e5148849ba8f52610b25ffd790fd8fcd859` |
| `chunk-KHU2YDJC.js` | 2277 | `e1a58e910bd3dfc739515b09830b0048aa909c138b559380c4c7d09f6a33ba62` |
| `chunk-KT6A7A3W.js` | 589 | `a4ef16e7387105fe09b41966c62cb891464f530cab9ff0806f6d754ecf237468` |
| `chunk-M3LYFGH2.js` | 11959 | `d8345bee0f4cca5d13f5c888b53ced47cdc8329ae43f800f087d1f737ef5680d` |
| `chunk-MMFBNUL5.js` | 1881 | `123eb8b17ca54ded1fbfc3e730c66097028993c208c1b34dbb39c94aeb19bd10` |
| `chunk-MWQTLEN6.js` | 12122 | `1b4d28976bffcaab2f6edefbd9d4cc3b36a69820f5d65a382cbdbc02aa34c3be` |
| `chunk-NP66M6OF.js` | 3418 | `ec307fb31039d42392267d2f7bfa82caf25652f712c2fd12ad4af11a09c4f68d` |
| `chunk-NUVMNPDC.js` | 280968 | `b790ba9db295f7b7a3a61b2ee6ebf8abfdd2e1b22aa9612bdd9800c438a7d6a3` |
| `chunk-NX4W3QY3.js` | 13738 | `b72eb79ef2a294e98983fcca9d2a4f1688f77676fea0e4f14bca82d9613d521f` |
| `chunk-QCBDBSY4.js` | 13446 | `a2e58fc8361e744364eb8ec0c677f58ec79d70781b71d64c704b3f0c959ac17f` |
| `chunk-QILAN4IF.js` | 49467 | `73440517647cdfff2c036d0ef11283a31677efb01a29f85c81e7c068048779b6` |
| `chunk-QMROW5CU.js` | 1427 | `db86b6e7e725175d4171e0a8e7ea7fbc557feb907cf1d6a3d325922741e63a7b` |
| `chunk-QO3VV7S3.js` | 2526 | `7b26d115647bbc37b274ab598656a4b063ca0019f5f0cb0a2ebaae09f8756e96` |
| `chunk-QWU6UPMN.js` | 646 | `1fee706cb921b7cbe7adb25ed8cf63f1721adf9c9705d2fbb7d988c8ba12bace` |
| `chunk-R44QA4FJ.js` | 6471 | `d27f77030638ac6fdc806008d29ceed2c96f46a7d34ae6b0b0e4e13108c30965` |
| `chunk-TB3GVMTM.js` | 296776 | `f2401c8449d76558247f1468264877102bca6cabc0532b74951108eb940b3576` |
| `chunk-THZANLPD.js` | 15681 | `04dad6aec516058445a6e7b5e6bff7664d4cba54a92105ae8e7832396b9c1e52` |
| `chunk-TLT4NNQO.js` | 8500 | `e398811a1ff145c02b767d1037e7127bbf2508aba72ea463f799058523c060be` |
| `chunk-UMC36RQS.js` | 830017 | `561d320a897ea9c2c24647dc0c5c9e3a691d0ceddf15bdee393dfb83f51ef730` |
| `chunk-UVJQLKCT.js` | 13599 | `d6212ebdca3dc521f9601a1d8a5f3c39f8e3dfe89e145d09d5be769e66876716` |
| `chunk-VPDBKWUY.js` | 4549 | `3665cd2ad63b0e607936ca9942a4c905a572fa021b8604270e0784eadc37617f` |
| `chunk-VPXL33D3.js` | 12739 | `a74aaeae05fce74ccac828d7f4ab4510832fac563fd63a29b19dda590061b8fe` |
| `chunk-WB55FQ5D.js` | 11480 | `487c0d62330b2d2a2cd5f46d2cd3a8459d15691a1f038ce8e730dd50862ffba9` |
| `chunk-WBF3HWFS.js` | 47196 | `07d22aa23e38ef41d984ddde58091cbb2c3cc16a3c31ffba51ff900950307ffc` |
| `chunk-WD6WM3AF.js` | 4266 | `00e6f7fe8bf6b66f260f93099d9dcda9993725fb81cf7c404325d5bbd5e895d4` |
| `chunk-WPYYOHAN.js` | 306 | `c3ce1f5ac3046afb9e41925d2fd86a93e86eb5cb0ef62521895c404756917157` |
| `chunk-WRMMCOTK.js` | 13687 | `7ebf1bcf2f979ff61f84c2d10f0ef2f481dc2d4777da2f0c3fe86a3974006d54` |
| `chunk-XZ7OIWJX.js` | 70609 | `1df85791fa15a32daa1b3509b1e858d279a1168b5691cffdc7760573851b68f8` |
| `chunk-YCUFPXY4.js` | 8429 | `6b405a5f35f7bedda02bb94f1c9069d96d693486fd2ef00fad54a4263d18ab1a` |
| `chunk-ZB2AICHO.js` | 1814 | `48deaa823207218b5b10da5c562a4a081865b8fbee2f6bc012e5f11895de5116` |
| `chunk-ZF5VADQB.js` | 10626 | `3c7ca2a85cc87339572823c920f47683df67c92ba59873c9e2a5c82e2b23bc33` |
| `chunk-ZOOL63PE.js` | 15207 | `876de1ba40e7a4662c0f43fef850696d3290332c2e65cfeff64be55ce14a1ed8` |
| `chunk-ZSXVZ4BF.js` | 11175 | `cd3d025be2147eb132073f6c9d44b88d95bb713d7a74d2983894ab17c4ad309e` |
| `favicon.ico` | 28087 | `caefd1a09d98031378f2262501eab1b0d232fc4600c598281ec73e04d07ca29d` |
| `index.html` | 18440 | `08421c58065485e1adbda308cda22150ce79925a6680beae8fd5d77c44792b82` |
| `main-3E2P25YF.js` | 1829133 | `d87eb756e5b38578c85e9f515070f56a49f8aca8a7b609b76cac4590cb911c77` |
| `monthly-revenue-preview.html` | 7675 | `d8a284a3b306eb6352bbf325eef49069f9f96d642c338de5938bfdd195af73b9` |
| `polyfills-B6TNHZQ6.js` | 34579 | `e58411db71b908616c5c212d2373e7b5ab79055c7987e0836e64b259da72507f` |
| `styles-C7MJUOTV.css` | 164227 | `d74e7935e50e314882bf5054572422b8c93d7a64ad0db5d76df444cbbb09ae90` |
| `tableConvert.com_f92q5m.json` | 128537 | `f4080cc46fd48e411a6a48d5d282a17e36d61ee354df8a15c830bbb1e314ec63` |
| `test-integration.html` | 4552 | `7f679132612ff97a26368c5a3d99d72f8920878525773407e6220fdd1b315e9c` |