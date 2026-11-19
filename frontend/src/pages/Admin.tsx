import React, { useEffect, useState } from 'react';
import { AdminDashboard, AdminNavigation } from '../components/admin';
import { BlogList, BlogEditor } from '../components/blog';
import { VolumeSorter } from '../components/blog/VolumeSorter';
import { blogService, type BlogChapter, type HomeFeature } from '../services/blog';
import type { BlogPost } from '../types';

type AdminView = 'dashboard' | 'blog-list' | 'blog-editor' | 'blog-create';

export const Admin: React.FC = () => {
  const [currentView, setCurrentView] = useState<AdminView>('dashboard');
  const [editingPost, setEditingPost] = useState<BlogPost | null>(null);
  const [openVolume, setOpenVolume] = useState<string | null>(null);
  const [volumeVersion, setVolumeVersion] = useState(0);
  const [homeSelection, setHomeSelection] = useState<HomeFeature[]>([]);
  const [homeError, setHomeError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    blogService.home()
      .then((response) => {
        if (active) setHomeSelection(response.selection || []);
      })
      .catch(() => {
        if (active) setHomeSelection([]);
      });
    return () => {
      active = false;
    };
  }, [volumeVersion]);

  const placeOnHome = async (kind: 'post' | 'volume', subject: string, sortOrder: number | null) => {
    try {
      const response = await blogService.placeOnHome(kind, subject, sortOrder);
      setHomeSelection(response.selection || []);
      setHomeError(null);
    } catch (err) {
      setHomeError(err instanceof Error ? err.message : 'Could not update the home page.');
    }
  };
  const handleEditVolume = (title: string) => {
    setOpenVolume(title);
    setEditingPost(null);
    setCurrentView('blog-list');
  };

  const handleEditChapter = async (chapter: BlogChapter) => {
    try {
      const response = await blogService.getPostById(chapter.id);
      setEditingPost(response.data);
      setCurrentView('blog-editor');
    } catch (error) {
      console.error('Error fetching chapter:', error);
    }
  };

  const handleDeleteChapter = async (chapter: BlogChapter) => {
    if (!window.confirm(`Delete "${chapter.title}"? This cannot be undone.`)) return;
    try {
      await blogService.deletePost(chapter.id);
      setVolumeVersion((version) => version + 1);
    } catch (error) {
      console.error('Error deleting chapter:', error);
    }
  };

  const handleEditPost = async (post: BlogPost) => {
    try {
      // Fetch the full post data including content
      const response = await blogService.getPostById(post.id);
      const fullPost = response.data || response;
      setEditingPost(fullPost);
      setCurrentView('blog-editor');
    } catch (error) {
      console.error('Error fetching full post data:', error);
      // Fallback to using the partial post data
      setEditingPost(post);
      setCurrentView('blog-editor');
    }
  };

  const handleCreatePost = () => {
    setEditingPost(null);
    setCurrentView('blog-create');
  };

  const handlePostSaved = () => {
    // Refresh the blog list view
    setCurrentView('blog-list');
    setEditingPost(null);
  };

  const handleCancelEdit = () => {
    setEditingPost(null);
    setCurrentView('blog-list');
  };

  const handleManagePosts = () => {
    setCurrentView('blog-list');
  };

  const renderBlogList = () => (
    <div>
      <div className="flex justify-between items-center mb-6">
        <h2 className="text-2xl font-bold text-gray-900">Manage Blog Posts</h2>
        <div className="space-x-3">
          <button
            onClick={handleCreatePost}
            className="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors"
          >
            Create New Post
          </button>
          <button
            onClick={() => setCurrentView('dashboard')}
            className="bg-gray-600 text-white px-4 py-2 rounded-md hover:bg-gray-700 transition-colors"
          >
            Back to Dashboard
          </button>
        </div>
      </div>
      <BlogList
        showAdminActions={true}
        onEdit={handleEditPost}
        homeSelection={homeSelection}
        onPlaceHome={placeOnHome}
      />
    </div>
  );

  const renderBlogEditor = () => {
    console.log('Editing post:', editingPost);
    return (
      <div>
        <div className="mb-6">
          <button
            onClick={() => setCurrentView('blog-list')}
            className="text-blue-600 hover:text-blue-800 font-medium text-sm transition-colors"
          >
            ← Back to Blog List
          </button>
        </div>
        <BlogEditor
          post={editingPost || undefined}
          onSave={handlePostSaved}
          onCancel={handleCancelEdit}
          onEditVolume={handleEditVolume}
          homeSelection={homeSelection}
          onPlaceHome={placeOnHome}
        />
      </div>
    );
  };

  const getPageTitle = () => {
    switch (currentView) {
      case 'dashboard':
        return 'Admin Dashboard';
      case 'blog-list':
        return 'Blog Management';
      case 'blog-editor':
      case 'blog-create':
        return editingPost ? 'Edit Post' : 'Create New Post';
      default:
        return 'Admin Dashboard';
    }
  };

  return (
    <div className="min-h-screen bg-gray-50">
      <AdminNavigation 
        currentView={currentView}
        onViewChange={setCurrentView}
      />
      
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div className="mb-8">
          <h1 className="text-3xl font-bold text-gray-900">
            {getPageTitle()}
          </h1>
        </div>

        {currentView === 'dashboard' && (
          <AdminDashboard
            onCreatePost={handleCreatePost}
            onManagePosts={handleManagePosts}
          />
        )}
        {currentView === 'blog-list' && (
          <>
            {homeError ? <p className="text-sm text-red-600 mb-4">{homeError}</p> : null}
            <VolumeSorter
              refreshKey={volumeVersion}
              openRequest={openVolume}
              onOpenChange={setOpenVolume}
              onEditChapter={handleEditChapter}
              onDeleteChapter={handleDeleteChapter}
              homeSelection={homeSelection}
              onPlaceHome={placeOnHome}
            />
            {!openVolume ? renderBlogList() : null}
          </>
        )}
        {(currentView === 'blog-editor' || currentView === 'blog-create') && renderBlogEditor()}
      </div>
    </div>
  );
};