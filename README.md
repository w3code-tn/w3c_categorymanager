# w3c_categorymanager

## 🇫🇷 Gestionnaire de Catégories

![Capture d’écran](Documentation/Images/category_manager.png)

### Description
Cette extension TYPO3 permet de gérer facilement les catégories dans une structure arborescente.  
Elle offre une interface utilisateur simplifiée pour :  
- Visualiser l’arborescence des catégories.  
- Créer et gérer des sous-catégories.  
- Activer / désactiver rapidement des catégories.  
- Gérer les traductions des catégories.
- Déplacer des catégories pour les ordonner  

### Fonctionnalités principales
- Interface en arbre avec gestion des nœuds (ouverture/fermeture).  
- Boutons d’action (Activer/désactiver, édition, ajout de sous-catégorie, traduction, déplacement).  
- Intégration avec le système natif de catégories TYPO3 (`sys_category`).  
- Arbre des traductions fidèle à la hiérarchie de la langue par défaut : les parents non traduits restent visibles, grisés.  
- Traduction des parents manquants en une seule action.  

### Installation
Installer via Composer :  
```bash
composer require w3code/w3c-categorymanager
```

### Droits des utilisateurs
Pour un utilisateur non administrateur, le groupe backend doit autoriser :
- le module **Gestionnaire de catégories** ;
- la modification de la table `sys_category`, ainsi que le contenu de la page qui contient les catégories ;
- le champ « masqué » (`hidden`) pour activer / désactiver et pour traduire les parents manquants ;
- les champs « langue » (`sys_language_uid`) et « traduction de » (`l10n_parent`), et les langues concernées, pour traduire.

Les boutons correspondant aux droits manquants ne sont pas affichés.

### Utilisation
- Accéder au module **Category Manager** dans le backend TYPO3.  
- Naviguer dans l’arborescence.  
- Utiliser les boutons pour éditer, créer ou traduire les catégories. 
- vous pouvez trier avec le titre ascendant ou le sorting ascendant 
- vous pouvez filtrer en utilisant le champ filtrer
- en cliquant sur le bouton déplacer (il n'apparait que quand on trie avec le sorting ascendant) vou spouvez déplacer une catégorie pour changer son sorting.
- en cliquant sur le drapeau d'une catégorie dont un parent n'est pas traduit, vous choisissez de traduire aussi les parents ou uniquement cette catégorie. Les parents sont créés masqués, avec leur titre d'origine : il reste à les traduire puis à les activer. Cette option nécessite le droit de modifier le champ « masqué » des catégories.

### Auteur
Développé par [W3code](https://www.w3code.tn/), agence TYPO3 à Tunis et à Québec.

---

## 🇬🇧 Category Manager

![Screenshot](Documentation/Images/category_manager.png)

### Description
This TYPO3 extension provides an easy way to manage categories in a tree structure.  
It offers a simplified user interface to:  
- Visualize the category tree.  
- Create and manage subcategories.  
- Quickly toggle categories on/off.  
- Manage category translations.  
- Move categories to sort.

### Key Features
- Tree view interface with expandable/collapsible nodes.  
- Action buttons (edit, create subcategory, translation).  
- Integration with TYPO3’s native category system (`sys_category`).
- Translated trees follow the hierarchy of the default language: untranslated parents stay visible, greyed out.
- Translate all missing parents in one action.
- You can sort by title or by the sorting field
- You can filter using the input field
- If you click on the move button you can choose a target position to the category to sort it. (Only available on sort by sorting field)

### Installation
Install via Composer:  
```bash
composer require w3code/w3c-categorymanager
```

### User permissions
For non-admin users, the backend group has to allow:
- the **Category Manager** module;
- modifying the `sys_category` table, and the content of the page holding the categories;
- the `hidden` field, to toggle categories and to translate missing parents;
- the `sys_language_uid` and `l10n_parent` fields, and the languages concerned, to translate.

Buttons for missing permissions are not shown.

### Usage
- Open the **Category Manager** module in the TYPO3 backend.  
- Navigate through the category tree.  
- Use action buttons to edit, create or translate categories.  
- When you click the flag of a category whose parents are not translated, choose whether to translate the parents too or only this category. Parents are created hidden, with their original title: translate them, then enable them. This option requires the right to edit the "hidden" field of categories.

### Roadmap
- Improved UI/UX (drag & drop for categories).  
- Filters and search in the tree view.  

### Author
Developed by [W3code](https://www.w3code.tn/en/), a TYPO3 agency in Tunis and Quebec City.
