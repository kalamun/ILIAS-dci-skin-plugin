# Installation : plugin DciSkin (ILIAS 11)

Plugin d'interface (UserInterfaceHook, id `xdciskin`) qui complète le skin **dci** :
- menu de cours DCI avec progression ;
- menus principaux ;
- classe de page, sélecteur de langue ;
- image de connexion ;
- accordéons ;
- redirection vers une page d'accueil ;
- cache.

## Prérequis
- ILIAS 11.x, PHP 8.3 ou 8.4.
- Le skin **dci** installé (dépôt `ilias-dci-skin`). Le plugin n'agit que pour les utilisateurs qui ont ce skin.

## Installation
Depuis la racine d'ILIAS. **Le dossier doit s'appeler `DciSkin`.**

```bash
git clone -b ilias11 https://gitlab.dci.local/dci-dips/plugin-ilias/ilias-dci-skin-plugin.git public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/DciSkin
```

```bash
composer dump-autoload
```

```bash
php cli/setup.php build
```

```bash
php cli/setup.php update
```

Ensuite, dans **Administration > Plugins** : sur la ligne **DciSkin**, faire Actions > Installer, puis Activer.

`build` est indispensable : il enregistre les classes et la structure ilCtrl du plugin. Sans lui, ILIAS ne voit pas le plugin.

## Configuration
Dans **Administration > Plugins > DciSkin > Configurer** :
- **URL de la page d'accueil** : page affichée à la place du tableau de bord après la connexion, et cible du logo. Seules les URL `http(s)` ou relatives sont acceptées. Laisser vide pour garder le tableau de bord d'ILIAS.
- **Image de connexion** : image affichée sur la page de connexion.
- **Activer le cache** : n'a d'effet que si le cache global d'ILIAS est actif. L'écran affiche un avertissement sinon. Pour l'activer, dans `client.ini.php` :
  ```ini
  [cache]
  activate_global_cache = 1
  ```
  Choisir aussi un service (APCu ou Memcached) dans le setup d'ILIAS. Le plugin reste rapide sans cache.
- **Vider le cache** : bouton à utiliser après une modification de structure de cours si le cache est actif.

Pour afficher les menus « Cours » et « Centre de formation », placer `#COURSES_URI#` ou `#TRAINING_CENTER_URI#` comme lien d'une entrée du menu principal, dans **Administration > Menu principal**.

## Mise à jour

```bash
git -C public/Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/DciSkin pull
```

Relancer ensuite `composer dump-autoload`, `php cli/setup.php build` et `php cli/setup.php update`. Si l'administration des plugins propose « Mettre à jour » sur la ligne DciSkin, l'exécuter.

## Désinstallation
Dans **Administration > Plugins > DciSkin**, faire Désactiver, puis Désinstaller. Supprimer ensuite le dossier du plugin et relancer `composer dump-autoload`, puis `php cli/setup.php build`.

Le skin dci reste utilisable sans le plugin, mais sans menu de cours ni sélecteur de langue. Les plugins Card, Notifications et TrainingDashboard continuent de fonctionner. Card perd seulement le pré-cochage de la case « obligatoire ».

## Remarques
- Les administrateurs (rôle système) et le rôle global « Tutor » voient la mise en page DCI, mais pas les transformations de contenu.
- Les entrées du menu de cours visibles mais pas encore accessibles (préconditions, période de disponibilité) sont affichées grisées, sans lien.
