# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                          # everything, under a minute on 8 cores
tests/mutation/run.sh --path=modules/popups/src/StoredLayout.php --min=0 # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                              # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in. CI installs pcov itself (job *Mutation tests*)
and needs no container.

Mutated: `modules/popups/src` (the core: who may see a popup, where and when it shows, the stored text, the pick
lists) and `modules/popups-wordpress/src/Updates.php` (the update notice). The adapters are tested in browsers
(`tests/e2e/`), not here. A new path goes into `paths` in `settings` **and** into `<source>` in `phpunit.xml`; without
the second, every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first, the suite as it was | 1670 | 1061 | 192 | 417 | 63.53 % |
| 2026-12-31, with the tests the first run asked for | 1671 | 1370 | 79 | 222 | 81.99 % |

"Noticed" includes the one mutant that made a test run forever and was stopped.

The first run found one defect: when the lookup of the current page failed, the page counted as an ordinary one, so a
popup chosen for certain places could show on a page the CMS refuses to the visitor. It counts as refused now
(`Page::current()`, test in `tests/Unit/PageJoomlaTest.php`).

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   most survivors of the first run passed a check of one property, or `toEqual`, for which `''` and `null` are equal.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 222.**

| Where | Mutants | Why |
|---|---|---|
| Constants: the allowed values, limits and the table of accented letters in `PopupSettings` (134), the lists of files in `Installation` (43), the sources and limits of `OptionSearch` (12), `Updates` (2) | 191 | PHP does not execute a constant, so Pest reports a mutant there as not covered whatever the tests do. Their values are tested: every limit at its edge, the file lists against the files on disk, each allowed value by name |
| `Assets`, `CustomizerAssets`, `CustomizerPicker`, `CustomizerTranslations` | 24 | They hand files to YOOtheme's own classes, which are not in this repo. Tested in the browser: the picker suite and every popup that opens |
| `Visitor` (5), `Page.php:44` (1), `SiteTimezone.php:17` (1) | 7 | The WordPress side is chosen by `function_exists()` on a WordPress function, which a unit test cannot define for one test only. Tested in the browser: audiences, roles and the weekly schedule on a real site |

**Survived, 79.** Read one by one on 2026-12-31:

| Kind | Mutants |
|---|---|
| Defaults of the constructor of `PopupSettings`: it is private and `fromProps()` names every argument | 13 |
| `-1` → `-0` in `preg_split`: the same number | 6 |
| A default nobody can see: `?? ''` → `?? 'PEST Mutator was here!'`, then read as a list of ids, countries, hosts or a clock time (the text holds none), or compared with one word | 21 |
| `fromProps()`: three items of a local list that nothing reads afterwards (`trigger`, `selector`, `frequency`) | 3 |
| A cast, `array_values`, `trim` or `ltrim` that changes nothing for the values that can arrive | 19 |
| `true` → `false` as the value of a set that is read by its keys | 2 |
| `PopupSettings::slug()`: what iconv does with a letter the table lacks differs between servers, so no test pins it | 3 |
| Two ways to the same result: `(int) '09:30'` reads the hours as `(int) '09'` does; `null` never reaches `bool()`; a popup's name does not change whether `SiteWideNotice` counts it; an empty timezone name is refused by PHP and caught | 4 |
| `Installation`: an unknown module name has no classes either way (2); `Assets`: asking twice gives the same version with and without the memory (1) | 3 |
| `Updates` (shared with the other plugins, tests in `UpdatesTest`): a missing header or checksum is unequal either way (2), `&&` → `\|\|` in front of `?? null` (1) | 3 |
| The rest, in `I18n`: no input found that tells them apart | 2 |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there.
- **A test in its own process (`tests/Unit/InstallationTest.php` starts PHP for some) is invisible here**: the coverage
  driver sees only the process of the test. What matters is tested in the process as well.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
