# Tools for Satisfactory

Everything a person who runs a Satisfactory dedicated server does in the game's Server Manager, from the panel, plus safety copies of the saves.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a Satisfactory server with the game, players, tier, phase, speed and time played](art/page.webp)

This is not an official tool. It has nothing to do with Coffee Stain Studios. **It has not been tried with a real game server**: everything was run on a real
panel and node against a pretended server (`tests/fake.py`) that answers the game's HTTPS API as its own document describes it. Where a third party reported
behaviour of a real server 1.2.5 that the document does not (field names, the required `GameModeSettings`, the certificate line in the console), the panel
follows it and also accepts the documented form.

## What you get

A page "Tools for Satisfactory" on every server that runs the game:

- **Overview**: the game, running or paused, players, tier, project phase, ticks per second, time played, and what is wrong in plain words: the reliable
  messaging port is not on the server, no world is loaded, the server is slow, no player password, settings that wait for a restart.
- **First set-up**: look at the server's certificate and compare it with the line the server printed into its own console, then claim the server (name,
  admin password, player password) or sign in.
- **Saves**: by game, with creative and mod marks. Save now, load, new game with starting area, upload, download, choose what loads at start, delete one
  or a whole game. **Before a load or a new game the running world is saved. Before a save is deleted or replaced the panel fetches a copy**, which goes
  back with one press. Of the safety saves the panel writes into the game itself, the newest five per game stay.
- **Settings**: pause when nobody is there, autosave interval, network quality, and the advanced game settings. The panel says before the first one that
  the world goes to creative mode and loses achievements for good, asks for a tick, and saves the world first.
- **Server**: save and restart, console commands of the game, the mods that lie on the server, rename, player password, disconnect.

The pictures show the pretended server.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Passwords and the certificate

The game makes its own certificate, so no authority can vouch for it. You trust its key once; every later request is tied to that key (curl public key
pinning) and nothing is sent to anything else. When the key changes, the page says so and, if you trust the new one, forgets the stored password.

The admin password and the token are stored encrypted with the panel's key and are never sent to a browser or written into the activity log. The player
password is not stored. The panel talks only to the server's own first allocation (or, when that is `0.0.0.0` or a loopback address, to the node's name),
on the game port over TCP. That port has to be reachable from the panel.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/satisfactorytools/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/satisfactorytools

The egg should have the reliable messaging port (`RELIABLE_PORT`, 8888) as an
extra allocation.

A server given to another owner does not take the password or the safety copies with it: the new owner trusts and signs in again, and does not see the
copies made before. They stay on the panel's disk until their days are over, and show again if the old owner gets the server back.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

## Every feature in pictures

### Connect the panel to the game

The page shows the server's certificate and says whether the console names the same one. You trust it once, then claim the server or sign in.

![The certificate of the server with a button to trust it](art/setup.webp)

### See how the game is doing

The running game, players, tier, project phase, ticks per second and time played. What needs a look is named.

![Overview of the running game with one warning about the missing player password](art/page.webp)

### Look after saves

Save the running world, load, download or delete a save, and choose which game loads at start. The panel keeps a copy of what is deleted or replaced.

![Saves of two games with their buttons, and a copy kept by the panel](art/saves.webp)

### Start a new game

Give it a name and a starting area. You are told who will be disconnected.

![Dialog for a new game with a name and a starting area](art/new.webp)

### Load another save

The running world is saved first.

![Dialog that asks before a save is loaded while two people play](art/load.webp)

### Delete a whole game

The panel keeps a copy of each save first.

![Dialog that asks before all saves of one game are deleted](art/delete.webp)

### Change settings

The settings the server reports, and the advanced rules of the world, each with a sentence.

![Server settings and the advanced rules of the world](art/settings.webp)

### Think before creative mode

The first advanced rule switches achievements off for good. You have to confirm it.

![Dialog that asks to confirm creative mode with a tick box](art/creative.webp)

### Run the server

Save and restart, send console commands, see the mods, rename the server and set the player password.

![Restart, console commands with an answer, mods, name and passwords](art/server.webp)

### Settings for the administrator

Say which eggs count as this game and how many safety copies are kept, how much space they get and for how long.

![Settings of the extension: eggs, number of copies, space and days](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## With Zrzur

With the extension Zrzur Bot, the owner of a server can be told on Zrzur when somebody else deletes a whole game, replaces the running one or trusts a
new certificate, and the administrator can send the same to a channel. Without Zrzur Bot nothing happens. The page has no other tie to Zrzur.

## With Plans

The owner of the panel can decide per game and egg where the page is open, how large an uploaded save may be, and whether console commands are offered.

## Settings

Admin, Extensions, Tools for Satisfactory:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of this game | empty | Empty: found by `FactoryServer` in the start command, or the name. Otherwise only these |
| Safety copies per server | 40 | Holds at once: older ones make room. Also the most saves of one game that can be deleted in one go |
| Space for copies per server (MB) | 2000 | On the panel's disk, `storage/app/satfx`. A change whose copy does not fit is refused |
| Keep copies for (days) | 30 | Removed when the next copy is made; the newest one stays |

## Rights

| Right | |
| --- | --- |
| `ext.satisfactorytools.view` | Overview, list of mods (with the file rights) |
| `ext.satisfactorytools.connect` | Trust the certificate, claim, sign in, rename, player password, disconnect |
| `ext.satisfactorytools.saves` | All of saves and copies, including downloading a world |
| `ext.satisfactorytools.settings` | Server and game settings |
| `ext.satisfactorytools.console` | Game commands, together with the panel's console right |
| `ext.satisfactorytools.restart` | Save and restart, together with the panel's restart right |

Commands that make or revoke API tokens, or open the API without a password, are refused: a token made that way would outlive the person's rights.

## Limits

- No player list, kick or ban: the game's API has none, only a count.
- Mods are only listed. Install them with the game's mod manager over SFTP; only mods with a server version work, and players need the same ones.
- The admin password is changed in the game. The API's description of that function is not clear enough to build on.
- The restart time of day and settings the panel does not know are left to the game.
- A save is checked only for the start of a save header before it is sent; the game checks the rest.
- Uploads go through the panel, so they are limited by its PHP upload limit (100 MB on the official image).
- The game has no restart function, only shutdown, so restarting is: save through the API, then the panel's restart.
- One change to a server works for 200 seconds at most. A deletion of a big game that does not finish in time deletes nothing and says how far it
  got; pressing delete again goes on from there.
- The panel keeps at least 500 MB free (more when a save is bigger) and refuses what would go below it, also a download.
- The other save tools of the panel (the extension Saves) keep doing files; this page links to it when installed.

## What leaves your panel

Nothing goes anywhere but to your own game server. Browsers never talk to the game server.

## Remove it

    blx remove satisfactorytools

blx keeps the two tables (stored certificate, encrypted password, list of copies) for a later reinstall. Safety copies stay on the panel's disk in `storage/app/satfx`; delete that folder if you do not want them.

## Build it yourself

    npm ci && npm run build      # types: npm run types, words: npm run words
    bash tests/run.sh <panel>    # every route on a test panel with a node; run.sh <panel> demo leaves a server to look at

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
