<script setup>
import { CloudArrowDownIcon } from '@heroicons/vue/24/outline';
import axios from 'axios';
import { useHostStore } from '../stores/hosts.js';

// type: 'files' or 'folders'
const props = defineProps(['type', 'identifier']);
const hostStore = useHostStore();

const requestFileDownload = () => {
  axios.get(`${LogViewer.basePath}/api/${props.type}/${props.identifier}/download/request`, {
    params: { host: hostStore.hostQueryParam },
  })
    .then((response) => {
      downloadFromUrl(response.data.url);
    }).catch((error) => {
      console.log(error);

      if (error.response && error.response.data) {
        alert(`${error.message}: ${error.response.data.message}. Check developer console for more info.`);
      }
    });
};

const downloadFromUrl = (url) => {
  const link = document.createElement('a');
  link.href = url;
  link.setAttribute('download', '');
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}
</script>

<template>
  <button @click="requestFileDownload">
    <slot>
      <CloudArrowDownIcon class="w-4 h-4 mr-2" />
      Download
    </slot>
  </button>
</template>
