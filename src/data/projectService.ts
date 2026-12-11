import type { Project } from './projects';

// Adaptez le port (ex: 8000) selon votre backend
const API_URL = `${import.meta.env.VITE_API_URL}/api/projects`;

// 1. LIRE (Récupérer tous les projets depuis la BDD)
export const getProjects = async (): Promise<Project[]> => {
    const res = await fetch(API_URL);
    if (!res.ok) throw new Error('Erreur de chargement des données');
    return res.json();
};

// 2. CRÉER (Ajouter un projet via l'admin)
export const createProject = async (project: Omit<Project, 'id'>): Promise<Project> => {
    const res = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(project),
    });
    return res.json();
};

// 3. MODIFIER (Mettre à jour un projet)
export const updateProject = async (id: string, project: Partial<Project>): Promise<Project> => {
    const res = await fetch(`${API_URL}/${id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(project),
    });
    return res.json();
};

// 4. SUPPRIMER (Effacer un projet)
export const deleteProject = async (id: string): Promise<boolean> => {
    const res = await fetch(`${API_URL}/${id}`, { method: 'DELETE' });
    return res.ok;
};